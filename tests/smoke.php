<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../panel/inc/auth.php';
function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
$_SESSION = [];
check(!csrf_check_value(''), 'Empty CSRF token accepted');
check(!csrf_check_value('wrong'), 'Missing CSRF session accepted');
$_SESSION['csrf'] = 'test-token';
check(csrf_check_value('test-token'), 'Valid CSRF token rejected');
check(!csrf_check_value('wrong'), 'Invalid CSRF token accepted');

class ManagePanel {}
require __DIR__ . '/../panels/BasePanelDriver.php';
require __DIR__ . '/../panels/PanelRegistry.php';
$first = new ManagePanel();
$second = new ManagePanel();
$driverA = PanelRegistry::driver('Manualsale', $first);
$driverB = PanelRegistry::driver('Manualsale', $second);
$manager = new ReflectionProperty(BasePanelDriver::class, 'manager');
check($manager->getValue($driverA) === $first, 'First driver has the wrong manager');
check($manager->getValue($driverB) === $second, 'Second driver has the wrong manager');
check(PanelRegistry::driver('unknown', $first) === null, 'Unknown driver accepted');
echo "Smoke tests passed.\n";
