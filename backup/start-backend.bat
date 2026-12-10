@echo off
echo Starting GraphMind PHP Backend on http://localhost:8000
echo Press Ctrl+C to stop
cd /d "%~dp0backend"
"C:\php\php.exe" -S localhost:8000 index.php
