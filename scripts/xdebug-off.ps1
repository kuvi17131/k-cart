# Disable Xdebug for PHP 8.5 (FPM + CLI)
wsl -d Ubuntu-Magento -u root -- bash -c "phpdismod -v 8.5 xdebug && systemctl restart php8.5-fpm && echo 'Xdebug loaded:' && php -r 'echo extension_loaded(\"xdebug\") ? \"YES\" : \"NO\"; echo PHP_EOL;'"
Write-Host "Xdebug DISABLED." -ForegroundColor Yellow
