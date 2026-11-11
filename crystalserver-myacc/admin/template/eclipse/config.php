<?php
defined('MYAAC') or die('Direct access not allowed!');

// The admin bootstrap does not load the public template's config.php.
// Operators can override this flag independently in config.local.php.
$config['eclipse_admin_enabled'] = $config['eclipse_admin_enabled']
    ?? (($config['template'] ?? '') === 'tibiacom' && ($config['eclipse_enabled'] ?? true));
