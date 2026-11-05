<?php
// Copy outside the webroot and Git. Set PAYMENT_CONFIG_FILE to that private file.
return [
    'db_dsn'=>'mysql:host=localhost;dbname=isolated_payments;charset=utf8mb4',
    'db_user'=>'payments', 'db_password'=>'',
    'environment'=>'test', 'receiver_id'=>'', 'sales_enabled'=>false,
    // Promotions affect new orders; existing snapshots retain their contract.
    'campaigns_enabled'=>false, 'campaign_admin_account_id'=>null,
    'archive_root'=>'/home/tibiaserver/payment-campaign-artifacts',
    'access_token'=>'', 'webhook_secret'=>'', 'public_base_url'=>'https://example.invalid',
];
