# Starts WSL2 Ubuntu-Magento, all Magento services, and keeps WSL alive until stop-magento.ps1 is run
Write-Host "Starting Magento 2.4.9 environment..." -ForegroundColor Cyan

# Start all services
wsl -d Ubuntu-Magento -u root -- bash -c "systemctl start mariadb valkey-server opensearch php8.5-fpm nginx cron"

# Keep WSL2 distro alive so it doesn't auto-stop while you browse
$existing = Get-CimInstance Win32_Process -Filter "Name='wsl.exe' AND CommandLine LIKE '%sleep infinity%'" -ErrorAction SilentlyContinue
if (-not $existing) {
    Start-Process -FilePath "wsl.exe" -ArgumentList "-d", "Ubuntu-Magento", "-u", "kuvi", "--", "sleep", "infinity" -WindowStyle Hidden
}

Write-Host "Service status:" -ForegroundColor Cyan
wsl -d Ubuntu-Magento -u root -- bash -c 'for s in mariadb valkey-server opensearch php8.5-fpm nginx cron; do printf "%-15s : %s\n" "$s" "$(systemctl is-active "$s")"; done'
Write-Host ""
Write-Host "Storefront : http://magento.test/" -ForegroundColor Green
Write-Host "Admin      : http://magento.test/admin" -ForegroundColor Green
Write-Host "(Run D:\magento-scripts\stop-magento.ps1 when finished to free RAM.)" -ForegroundColor DarkGray
