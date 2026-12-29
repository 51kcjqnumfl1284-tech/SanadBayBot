<?php
#قاعدة البيانات
require_once __DIR__ . '/bootstrap.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = mysqli_init();
mysqli_options($db, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
mysqli_real_connect($db,
  env('DB_HOST', 'localhost'),
  env('DB_USER'),     #اسم المستخدم
  env('DB_PASSWORD'), #كلمة المرور
  env('DB_NAME'),     #قاعدة البيانات
  (int) env('DB_PORT', 3306)
);
mysqli_set_charset($db, 'utf8mb4');
