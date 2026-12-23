# Stops Magento services and shuts down WSL2 cleanly (frees RAM)
Write-Host "Stopping Magento services..." -ForegroundColor Yellow
wsl -d Ubuntu-Magento -u root -- bash -c "systemctl stop nginx php8.5-fpm opensearch valkey-server mariadb cron"
Write-Host "Shutting down WSL2..." -ForegroundColor Yellow
wsl --shutdown
Write-Host "Stopped." -ForegroundColor Green
