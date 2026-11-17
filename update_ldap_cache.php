<?php
require_once __DIR__ . '/ldap_employees.php';
$employees = getEmployeesFromLDAP();
$cacheFile = __DIR__ . '/cache/employees.cache';
if (!is_dir(__DIR__ . '/cache')) {
    mkdir(__DIR__ . '/cache', 0755, true);
}
file_put_contents($cacheFile, serialize($employees));
echo "Cache updated at " . date('Y-m-d H:i:s') . "\n";