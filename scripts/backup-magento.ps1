# Backs up Magento database, env.php, composer files, and pub/media to D:\magento-backups
$timestamp = Get-Date -Format "yyyyMMdd-HHmmss"
$backupDir = "D:\magento-backups\$timestamp"
New-Item -ItemType Directory -Path $backupDir -Force | Out-Null
$wslBackupDir = "/mnt/d/magento-backups/$timestamp"

Write-Host "Backing up Magento 2.4.9 to $backupDir ..." -ForegroundColor Cyan
wsl -d Ubuntu-Magento -u root -- bash -c "set -e; mariadb-dump -u root --single-transaction --routines --triggers magento | gzip > '$wslBackupDir/magento-db.sql.gz'; cp /var/www/magento/app/etc/env.php '$wslBackupDir/env.php'; cp /var/www/magento/composer.json /var/www/magento/composer.lock '$wslBackupDir/'; tar -czf '$wslBackupDir/media.tar.gz' -C /var/www/magento/pub media"
Write-Host "Backup complete:" -ForegroundColor Green
Get-ChildItem $backupDir | Select-Object Name, @{N='MB';E={[math]::Round($_.Length/1MB,2)}} | Format-Table -AutoSize
