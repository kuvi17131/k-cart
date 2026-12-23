# Enable Xdebug for PHP 8.5 (FPM + CLI)
wsl -d Ubuntu-Magento -u root -- bash -c "phpenmod -v 8.5 xdebug && systemctl restart php8.5-fpm && php -v | grep -i xdebug"
Write-Host "Xdebug ENABLED (port 9003, IDE key VSCODE)." -ForegroundColor Green
