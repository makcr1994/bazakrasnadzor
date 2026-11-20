<?php
/* Заглушка (v32): файл переехал в /page/kadry/otpuska/. Убрать через месяц-два. */
$qs = (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '') ? ('?' . $_SERVER['QUERY_STRING']) : '';
header('Location: /page/kadry/otpuska/vacation_upload.php' . $qs, true, 301);
exit;
