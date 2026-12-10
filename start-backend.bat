@echo off
echo Starting GraphMind PHP backend on http://localhost:8000 ...
cd /d "%~dp0backend"

if not exist .env (
    echo.
    echo [!] backend\.env is missing. Copy backend\.env.example to backend\.env and fill in your values.
    pause
    exit /b 1
)
if not exist vendor\autoload.php (
    echo Installing PHP dependencies for the first time...
    call composer install --no-interaction
)

C:\xampp\php\php.exe -S localhost:8000 -t public public\index.php
pause
