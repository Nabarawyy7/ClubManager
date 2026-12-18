@echo off
setlocal
REM Start ClubManager: the Laravel API on port 8000 and the React app on port 5173, then open the browser.
REM Start MySQL in the XAMPP Control Panel first. Run setup.bat once before the first start.
set "ROOT=%~dp0..\.."
REM Laravel Herd and XAMPP keep their tools here; add them in case Windows has not picked them up.
if exist "%USERPROFILE%\.config\herd\bin" set "PATH=%USERPROFILE%\.config\herd\bin;%PATH%"
for /d %%D in ("%USERPROFILE%\.config\herd\bin\nvm\v*") do if exist "%%D\node.exe" set "PATH=%%D;%PATH%"
if exist "C:\xampp\mysql\bin" set "PATH=%PATH%;C:\xampp\mysql\bin"

if not exist "%ROOT%\backend\vendor\autoload.php" (
  echo Run scripts\windows\setup.bat first.
  pause
  exit /b 1
)

cd /d "%ROOT%\backend"
echo Updating the database tables...
call php artisan migrate --force
if errorlevel 1 (
  echo.
  echo Could not connect to MySQL. Start MySQL in the XAMPP Control Panel and try again.
  pause
  exit /b 1
)
REM Adds the Deliverable 05 demo data (indicators, statistics, staff) to a database seeded earlier; does nothing otherwise.
call php artisan db:seed --class=Database\Seeders\Deliverable05Seeder --force

cd /d "%ROOT%\frontend"
if not exist node_modules call npm install --no-audit --no-fund

echo Starting the servers...
REM PHP's built-in server is started directly: "php artisan serve" fails under some Herd PHP versions.
start "ClubManager API (keep open)" /d "%ROOT%\backend\public" cmd /k php -S 127.0.0.1:8000 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
start "ClubManager website (keep open)" /d "%ROOT%\frontend" cmd /k npm run dev -- --port 5173 --strictPort

timeout /t 8 /nobreak >nul
start "" http://localhost:5173
echo.
echo ClubManager is opening at http://localhost:5173
echo Sign in with admin@club.test / Password123
echo To stop it, close the two "keep open" windows.
pause
