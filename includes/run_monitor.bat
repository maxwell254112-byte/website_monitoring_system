@echo off
if exist "C:\php\php.exe" (
    "C:\php\php.exe" "%~dp0auto_monitor.php" --force
) else (
    php "%~dp0auto_monitor.php" --force
)
