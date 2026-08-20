@echo off
cd /d "%~dp0"

set PHP_BIN=
if exist "C:\php\php.exe" set PHP_BIN=C:\php\php.exe
if exist "C:\xampp\php\php.exe" set PHP_BIN=C:\xampp\php\php.exe
if "%PHP_BIN%"=="" (
    where php >nul 2>nul && for /f "delims=" %%i in ('where php') do set PHP_BIN=%%i
)

if "%PHP_BIN%"=="" (
    echo PHP not found.
    pause
    exit /b 1
)

set TASK_BAT=%~dp0includes\run_monitor.bat
schtasks /Create /TN "WebsiteMonitoringSystem" /TR "\"%TASK_BAT%\"" /SC MINUTE /MO 1 /RL LIMITED /F
if errorlevel 1 (
    echo Failed to create the scheduled task. Right-click this file and Run as administrator.
    pause
    exit /b 1
)

echo Created Windows task WebsiteMonitoringSystem (every 1 minute).
echo You can close the dashboard. Keep the computer on.
pause
