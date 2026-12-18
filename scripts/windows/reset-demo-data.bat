@echo off
setlocal
REM Delete everything in the clubmanager database and load the demo data again.
set "ROOT=%~dp0..\.."
REM Laravel Herd and XAMPP keep their tools here; add them in case Windows has not picked them up.
if exist "%USERPROFILE%\.config\herd\bin" set "PATH=%USERPROFILE%\.config\herd\bin;%PATH%"
for /d %%D in ("%USERPROFILE%\.config\herd\bin\nvm\v*") do if exist "%%D\node.exe" set "PATH=%%D;%PATH%"
if exist "C:\xampp\mysql\bin" set "PATH=%PATH%;C:\xampp\mysql\bin"

echo This DELETES all data in the ClubManager database and reloads the demo data.
echo Make a backup first with backup-database.bat if you want to keep anything.
choice /m "Continue"
if errorlevel 2 exit /b 1
cd /d "%ROOT%\backend"
call php artisan migrate:fresh --seed --force
if errorlevel 1 (echo FAILED. Is MySQL running? & pause & exit /b 1)
echo Demo data loaded. Sign in with admin@club.test / Password123
pause
