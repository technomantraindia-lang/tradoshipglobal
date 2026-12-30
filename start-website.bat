@echo off
cd /d "%~dp0"
set PHP=php
if exist C:\xampp\php\php.exe set PHP=C:\xampp\php\php.exe
echo Website:     http://localhost:8010
echo Admin panel: http://localhost:8010/admin/
start "" http://localhost:8010
%PHP% -S localhost:8010 router.php
pause
