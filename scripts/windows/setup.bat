@echo off
setlocal
REM ClubManager first-time setup on Windows (XAMPP MySQL + PHP 8.4.1 or newer + Composer + Node.js).
REM Run it once after cloning. Start MySQL in the XAMPP Control Panel first.
set "ROOT=%~dp0..\.."
REM Laravel Herd and XAMPP keep their tools here; add them in case Windows has not picked them up.
if exist "%USERPROFILE%\.config\herd\bin" set "PATH=%USERPROFILE%\.config\herd\bin;%PATH%"
for /d %%D in ("%USERPROFILE%\.config\herd\bin\nvm\v*") do if exist "%%D\node.exe" set "PATH=%%D;%PATH%"
if exist "C:\xampp\mysql\bin" set "PATH=%PATH%;C:\xampp\mysql\bin"

for %%T in (php composer npm) do (
  where %%T >nul 2>&1 || (echo %%T was not found. Install it ^(see README.md, Requirements^) and run this again. & pause & exit /b 1)
)

call php -r "exit(PHP_VERSION_ID >= 80401 ? 0 : 1);"
if errorlevel 1 (
  echo PHP 8.4.1 or newer is needed. XAMPP's own PHP is too old: install Laravel Herd ^(see README.md, Requirements^) and run this again.
  pause
  exit /b 1
)

echo [1/5] Installing the backend packages...
cd /d "%ROOT%\backend"
call composer install --no-interaction --no-progress || goto failed

echo [2/5] Creating backend\.env...
if not exist .env copy .env.example .env >nul
call php artisan key:generate --force || goto failed

echo [3/5] Creating the database tables (the clubmanager database is created if needed)...
call php artisan migrate --force || goto nodb

echo [4/5] Loading the demo data...
call php artisan db:seed --force || goto failed

echo [5/5] Installing the frontend packages...
cd /d "%ROOT%\frontend"
call npm install --no-audit --no-fund || goto failed

echo.
echo Setup finished. Run scripts\windows\start.bat to open ClubManager.
pause
exit /b 0

:nodb
echo.
echo Could not connect to MySQL. Check that MySQL is running in the XAMPP Control Panel
echo and that the DB_ lines in backend\.env match it (XAMPP default: root with an empty password).
pause
exit /b 1

:failed
echo.
echo Setup stopped because the step above failed. Read the message above, fix it, and run this again.
pause
exit /b 1
