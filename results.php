<?php
/* Заглушка (v34): переехал в /page/testirovanie/. Убрать через месяц-два. */
$qs = (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '') ? ('?' . $_SERVER['QUERY_STRING']) : '';
header('Location: /page/testirovanie/results.php' . $qs, true, 301);
exit;
