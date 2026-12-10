@echo off
echo Starting GraphMind Vue frontend on http://localhost:5173 ...
cd /d "%~dp0frontend"
if not exist node_modules (
    echo Installing npm dependencies for the first time...
    npm install
)
npm run dev
pause
