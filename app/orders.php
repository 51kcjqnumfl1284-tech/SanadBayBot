<?php
/** SANAD BAY - العمليات المالية: كل تغيير رصيد ذري ومسجَّل */
require_once __DIR__ . '/bootstrap.php';

/** يجب استدعاؤها داخل transaction. تعيد false إذا لم يكفِ الرصيد أو لم يوجد المستخدم */
function move_balance($sql, $user, $delta, $reason, $ref = '', $need_funds = false, $spent_delta = 0) {
    $row = $sql->query('SELECT coin, spent FROM users WHERE user=? FOR UPDATE', [$user]);
    if (!$row) { return false; }
    $after = round((float) $row[0]['coin'] + $delta, 8);
    if ($need_funds && $after < 0) { return false; }
    $sql->query('UPDATE users SET coin=?, spent=? WHERE user=?',
        [$after, round((float) $row[0]['spent'] + $spent_delta, 8), $user]);
    $sql->sql_write('sanad_ledger', ['user' => $user, 'delta' => round($delta, 8), 'balance_after' => $after,
        'reason' => $reason, 'ref' => (string) $ref]);
    return ['before' => (float) $row[0]['coin'], 'after' => $after];
}

/** المرحلة 1: حجز الرصيد قبل مخاطبة المزود. يمنع الخصم المزدوج وتكرار الرابط */
function reserve_order($sql, $user, $price, $api, $serv, $link, $qty) {
    $hash = hash('sha256', strtolower($link));
    try {
        return $sql->transaction(function ($sql) use ($user, $price, $api, $serv, $link, $qty, $hash) {
            if ($sql->sql_select('order_waiting', 'link', $link)) { return ['status' => 'duplicate']; }
            $sql->sql_write('sanad_order_intents', ['user' => $user, 'api' => $api, 'serv_num' => $serv,
                'link' => $link, 'active_link' => $hash, 'quantity' => $qty, 'price' => $price, 'status' => 'reserved']);
            $id = $sql->insert_id();
            $bal = move_balance($sql, $user, -$price, 'order', "intent:$id", true, $price);
            if ($bal === false) { throw new DomainException('funds'); }
            return ['status' => 'reserved', 'id' => $id] + $bal;
        });
    } catch (DomainException $e) {
        return ['status' => 'insufficient'];
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() == 1062) { return ['status' => 'duplicate']; }
        throw $e;
    }
}

/** إلغاء حجز لم يُنفَّذ: يعيد الرصيد مرة واحدة فقط */
function release_order($sql, $intent_id, $from_status, $error) {
    return $sql->transaction(function ($sql) use ($intent_id, $from_status, $error) {
        $i = $sql->query('SELECT * FROM sanad_order_intents WHERE id=? FOR UPDATE', [$intent_id]);
        if (!$i || $i[0]['status'] !== $from_status) { return false; }
        move_balance($sql, $i[0]['user'], (float) $i[0]['price'], 'order_failed_refund', "intent:$intent_id", false, -(float) $i[0]['price']);
        $sql->query("UPDATE sanad_order_intents SET status='failed', active_link=NULL, error=? WHERE id=?", [$error, $intent_id]);
        return $i[0];
    });
}

/** تسجيل الطلب المقبول لدى المزود ضمن order_waiting */
function record_placed($sql, $intent_id, array $waiting) {
    $sql->transaction(function ($sql) use ($intent_id, $waiting) {
        if ($sql->query('SELECT 1 FROM order_waiting WHERE api=? AND order_id=? FOR UPDATE', [$waiting['api'], $waiting['order_id']])) {
            throw new RuntimeException('duplicate provider order id');
        }
        $sql->sql_write('order_waiting', $waiting);
        $sql->query("UPDATE sanad_order_intents SET status='placed', provider_order_id=? WHERE id=?", [$waiting['order_id'], $intent_id]);
    });
}

/**
 * إغلاق طلب حسب حالة المزود (Completed / Canceled / Partial).
 * الصف يُقفل ويُحذف داخل نفس المعاملة فلا يتكرر الاسترجاع.
 */
function close_order($sql, $api, $order_id, $state, $remains) {
    return $sql->transaction(function ($sql) use ($api, $order_id, $state, $remains) {
        $rows = $sql->query('SELECT * FROM order_waiting WHERE order_id=? AND api=? FOR UPDATE', [$order_id, $api]);
        if (!$rows) { return false; }
        $o = $rows[0];
        $price = (float) $o['price'];
        $qty = (float) $o['num_order'];
        $refund = 0; $left = 0;
        $cap = "[#طلب_مكتمل]" . $o['caption'];
        if ($state === 'Canceled') {
            $refund = $price;
            $cap = "[#طلب_ملغي]" . $o['caption'] . "\nتم استرجاع الرصيد إلى حسابك : $price$";
        } elseif ($state === 'Partial') {
            $left = max(0, min((float) $remains, $qty));
            $refund = $qty > 0 ? round($left * ($price / $qty), 8) : 0;
            $cap = "[#طلب_مكتمل_جزئيا]" . $o['caption'] . "\nالمتبقي : $left\nتم استرجاع رصيد الكمية المتبقية : $refund$";
        }
        if ($refund > 0) {
            move_balance($sql, $o['user'], $refund, 'order_' . strtolower($state), "api:$api/order:$order_id", false, -$refund);
        }
        $sql->sql_write('order_done', ['user' => $o['user'], 'type' => $state, 'caption' => $cap, 'api' => $api,
            'price' => $price, 'order_id' => $order_id, 'remains' => $left, 'num_order' => $o['num_order']]);
        $sql->query('DELETE FROM order_waiting WHERE order_id=? AND api=?', [$order_id, $api]);
        $sql->query("UPDATE sanad_order_intents SET status='closed', active_link=NULL WHERE api=? AND provider_order_id=?", [$api, $order_id]);
        return $o + ['final_caption' => $cap, 'refund' => $refund];
    });
}
