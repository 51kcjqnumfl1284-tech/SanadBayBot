<?php
#قاعدة البيانات
require_once __DIR__ . '/bootstrap.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = mysqli_connect(
  env('DB_HOST', 'localhost'),
  env('DB_USER'),     #اسم المستخدم
  env('DB_PASSWORD'), #كلمة المرور
  env('DB_NAME')      #قاعدة البيانات
);
mysqli_set_charset($db, 'utf8mb4');
