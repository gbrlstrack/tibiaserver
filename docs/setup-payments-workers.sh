#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
repo=/home/tibiaserver/crystalserver
config=/home/tibiaserver/payments.php
if [[ $EUID -ne 0 ]]; then
    echo 'Execute com sudo no servidor.' >&2
    exit 1
fi
[[ -f "$repo/crystalserver-myacc/payments/bin/reconcile-cycle.php" && -f "$config" ]]
php -l "$repo/crystalserver-myacc/payments/bin/reconcile-cycle.php"
runuser -u www-data -- test -r "$config"
backup=$(mktemp -d /root/crystalserver-workers.XXXXXXXX)
printf 'Backup privado de unidades existentes: %s\n' "$backup"
for name in crystal-payments-worker.service crystal-payments-worker.timer crystal-payments-reconcile.service crystal-payments-reconcile.timer; do
    if [[ -e /etc/systemd/system/$name ]]; then
        cp -a "/etc/systemd/system/$name" "$backup/"
    fi
done
cat > /etc/systemd/system/crystal-payments-worker.service <<'UNIT'
[Unit]
Description=Crystal payments webhook processing
After=network-online.target
Wants=network-online.target
StartLimitIntervalSec=0

[Service]
Type=oneshot
User=www-data
Group=www-data
WorkingDirectory=/home/tibiaserver/crystalserver/crystalserver-myacc
Environment=PAYMENT_CONFIG_FILE=/home/tibiaserver/payments.php
ExecStart=/usr/bin/php payments/bin/worker.php 50
TimeoutStartSec=20min
UMask=0077
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ProtectHome=read-only
UNIT
cat > /etc/systemd/system/crystal-payments-reconcile.service <<'UNIT'
[Unit]
Description=Crystal payments reconciliation with persistent cursor
After=network-online.target
Wants=network-online.target
StartLimitIntervalSec=0

[Service]
Type=oneshot
User=www-data
Group=www-data
WorkingDirectory=/home/tibiaserver/crystalserver/crystalserver-myacc
Environment=PAYMENT_CONFIG_FILE=/home/tibiaserver/payments.php
StateDirectory=crystalserver-payments
StateDirectoryMode=0700
ExecStart=/usr/bin/php payments/bin/reconcile-cycle.php
TimeoutStartSec=20min
UMask=0077
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ProtectHome=read-only
UNIT
for kind in worker reconcile; do
    interval=1
    if [[ $kind == reconcile ]]; then interval=5; fi
    cat > "/etc/systemd/system/crystal-payments-$kind.timer" <<UNIT
[Unit]
Description=Crystal payments $kind schedule

[Timer]
OnBootSec=10s
OnUnitInactiveSec=${interval}s
AccuracySec=1s
Unit=crystal-payments-$kind.service

[Install]
WantedBy=timers.target
UNIT
done
chmod 644 /etc/systemd/system/crystal-payments-{worker,reconcile}.{service,timer}
systemd-analyze verify /etc/systemd/system/crystal-payments-{worker,reconcile}.{service,timer}
systemctl daemon-reload
systemctl reset-failed crystal-payments-worker.service crystal-payments-reconcile.service
systemctl enable --now crystal-payments-worker.timer crystal-payments-reconcile.timer
systemctl start crystal-payments-worker.service crystal-payments-reconcile.service
systemctl is-active crystal-payments-worker.timer crystal-payments-reconcile.timer
systemctl list-timers 'crystal-payments-*' --no-pager
journalctl -u crystal-payments-worker.service -u crystal-payments-reconcile.service -n 10 --no-pager
