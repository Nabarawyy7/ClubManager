@echo off
setlocal
REM NFR-12: restore the clubmanager database from a file made by backup-database.bat.
REM Usage: restore-database.bat backups\clubmanager_2026-12-20_2300.sql
set "ROOT=%~dp0..\.."
REM Laravel Herd and XAMPP keep their tools here; add them in case Windows has not picked them up.
if exist "%USERPROFILE%\.config\herd\bin" set "PATH=%USERPROFILE%\.config\herd\bin;%PATH%"
for /d %%D in ("%USERPROFILE%\.config\herd\bin\nvm\v*") do if exist "%%D\node.exe" set "PATH=%%D;%PATH%"
if exist "C:\xampp\mysql\bin" set "PATH=%PATH%;C:\xampp\mysql\bin"

if "%~1"=="" (
  echo Give the backup file to restore, for example:
  echo   restore-database.bat "%ROOT%\backups\clubmanager_2026-12-20_2300.sql"
  dir /b /o-d "%ROOT%\backups\clubmanager_*.sql" 2>nul
  exit /b 1
)
if not exist "%~1" (echo File not found: %~1 & exit /b 1)
where mysql >nul 2>&1 || (echo mysql was not found. Install XAMPP in C:\xampp or add MySQL's bin folder to PATH. & exit /b 1)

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

echo This replaces ALL data in the %DB_DATABASE% database with the contents of:
echo   %~1
choice /m "Continue"
if errorlevel 2 exit /b 1

set "MYSQL_PWD=%DB_PASSWORD%"
mysql --host=%DB_HOST% --port=%DB_PORT% --user=%DB_USERNAME% --default-character-set=utf8mb4 %DB_DATABASE% < "%~1"
if errorlevel 1 (echo Restore FAILED. & exit /b 1)
set "MYSQL_PWD="
echo Restore finished.
exit /b 0
