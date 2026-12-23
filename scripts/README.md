# Magento Open Source 2.4.9 — Local WSL2 Environment (D: Drive)

## URLs
- **Storefront:** http://magento.test/
- **Admin:** http://magento.test/admin (user: `kuvi`, email: `kuvi@magento.test`)

## Key Paths (Windows / D: Drive)
- **WSL2 Virtual Disk:** `D:\WSL\Ubuntu-Magento\ext4.vhdx`
- **WSL2 Swap File:** `D:\WSL\swap.vhdx` (configured in `C:\Users\ELCOT\.wslconfig`)
- **Installers:** `D:\magento-installers\`
- **Backups:** `D:\magento-backups\`
- **Exports:** `D:\magento-exports\`
- **Scripts:** `D:\magento-scripts\`

## Key Paths (Inside Ubuntu-Magento)
- **Magento Root:** `/var/www/magento` (owned by `kuvi:www-data`)
- **Nginx Vhost:** `/etc/nginx/conf.d/magento.conf`
- **PHP 8.5 INI:** `/etc/php/8.5/fpm/php.ini` and `/etc/php/8.5/cli/php.ini`
- **MariaDB Config:** `/etc/mysql/mariadb.conf.d/99-magento.cnf`
- **OpenSearch Config:** `/etc/opensearch/opensearch.yml` (`-Xms512m -Xmx512m`)
- **Valkey 9 Config:** `/etc/valkey/valkey.conf`

## Windows Hosts File (Run PowerShell as Administrator once)
```powershell
Add-Content -Path "C:\Windows\System32\drivers\etc\hosts" -Value "`r`n127.0.0.1 magento.test"
```

## PowerShell Helper Scripts
```powershell
D:\magento-scripts\start-magento.ps1   # Start WSL2 + all services
D:\magento-scripts\stop-magento.ps1    # Stop services + shut down WSL2 (frees RAM)
D:\magento-scripts\backup-magento.ps1  # Backup DB, env.php, composer.*, media to D:\magento-backups
D:\magento-scripts\xdebug-on.ps1       # Enable Xdebug (port 9003, IDE key VSCODE)
D:\magento-scripts\xdebug-off.ps1      # Disable Xdebug (recommended for speed)
```

## Common `bin/magento` Commands (run inside Ubuntu as `kuvi`)
```bash
cd /var/www/magento
bin/magento cache:flush
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f
bin/magento indexer:reindex
bin/magento indexer:status
bin/magento deploy:mode:show
```

## Troubleshooting
- **502 Bad Gateway:** `sudo systemctl restart php8.5-fpm nginx`
- **OpenSearch connection error:** `sudo systemctl restart opensearch && curl http://127.0.0.1:9200`
- **Valkey/Redis error:** `sudo systemctl restart valkey-server && valkey-cli ping`
- **Low RAM on Windows:** Run `D:\magento-scripts\stop-magento.ps1` when not developing.
- **Check logs:**
  - `/var/log/nginx/magento.error.log`
  - `/var/www/magento/var/log/exception.log`
  - `/var/www/magento/var/log/system.log`
