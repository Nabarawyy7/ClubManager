@echo off
setlocal EnableDelayedExpansion
REM NFR-11: back up the clubmanager MySQL database to backups\ and keep the 7 newest copies.
REM Schedule it daily with Windows Task Scheduler (Action: start this file).
REM The database settings are read from backend\.env.
set "ROOT=%~dp0..\.."
REM Laravel Herd and XAMPP keep their tools here; add them in case Windows has not picked them up.
if exist "%USERPROFILE%\.config\herd\bin" set "PATH=%USERPROFILE%\.config\herd\bin;%PATH%"
for /d %%D in ("%USERPROFILE%\.config\herd\bin\nvm\v*") do if exist "%%D\node.exe" set "PATH=%%D;%PATH%"
if exist "C:\xampp\mysql\bin" set "PATH=%PATH%;C:\xampp\mysql\bin"

where mysqldump >nul 2>&1 || (echo mysqldump was not found. Install XAMPP in C:\xampp or add MySQL's bin folder to PATH. & exit /b 1)

set "DB_HOST=127.0.0.1"
set "DB_PORT=3306"
set "DB_DATABASE=clubmanager"
set "DB_USERNAME=root"
set "DB_PASSWORD="
for /f "usebackq tokens=1,* delims==" %%A in ("%ROOT%\backend\.env") do (
  if "%%A"=="DB_HOST" set "DB_HOST=%%B"
  if "%%A"=="DB_PORT" set "DB_PORT=%%B"
  if "%%A"=="DB_DATABASE" set "DB_DATABASE=%%B"
  if "%%A"=="DB_USERNAME" set "DB_USERNAME=%%B"
  if "%%A"=="DB_PASSWORD" set "DB_PASSWORD=%%B"
)

set "DIR=%ROOT%\backups"
if not exist "%DIR%" mkdir "%DIR%"
for /f %%T in ('powershell -NoProfile -Command "Get-Date -Format yyyy-MM-dd_HHmm"') do set "STAMP=%%T"
set "FILE=%DIR%\clubmanager_%STAMP%.sql"

REM The password goes through an environment variable so it never appears on the command line.
set "MYSQL_PWD=%DB_PASSWORD%"
mysqldump --host=%DB_HOST% --port=%DB_PORT% --user=%DB_USERNAME% --single-transaction --routines --default-character-set=utf8mb4 %DB_DATABASE% > "%FILE%"
if errorlevel 1 (
  echo Backup FAILED. Is MySQL running?
  del "%FILE%" 2>nul
  exit /b 1
)
set "MYSQL_PWD="
echo Backup saved: %FILE%

REM Keep the 7 newest backups.
set /a N=0
for /f "delims=" %%F in ('dir /b /o-d "%DIR%\clubmanager_*.sql"') do (
  set /a N+=1
  if !N! gtr 7 del "%DIR%\%%F"
)
exit /b 0
