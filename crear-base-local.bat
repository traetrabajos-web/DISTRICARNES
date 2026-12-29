@echo off
setlocal
cd /d "%~dp0"
title DISTRICARNES - crear base local

set "PHP="
for %%P in (php.exe) do if not "%%~$PATH:P"=="" set "PHP=%%~$PATH:P"
if not defined PHP if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if not defined PHP if exist "D:\xampp\php\php.exe" set "PHP=D:\xampp\php\php.exe"
if not defined PHP if exist "G:\xampp\php\php.exe" set "PHP=G:\xampp\php\php.exe"
if not defined PHP for /d %%D in ("C:\laragon\bin\php\php-8*") do if exist "%%D\php.exe" set "PHP=%%D\php.exe"
if not defined PHP if exist "C:\php\php.exe" set "PHP=C:\php\php.exe"
if not defined PHP (
  echo No se encontro PHP. Instala XAMPP con PHP 8 y vuelve a ejecutar este archivo.
  pause
  exit /b 1
)
for %%D in ("%PHP%") do set "PHPDIR=%%~dpD"
echo Usando "%PHP%"

rem Activa solo las extensiones que esten apagadas en php.ini
set "OPTS="
if exist "%PHPDIR%ext" set OPTS=-d extension_dir="%PHPDIR%ext"
for %%E in (openssl curl mbstring pdo_pgsql) do call :extension %%E

echo.
"%PHP%" %OPTS% scripts\crear_base_local.php
pause
exit /b 0

:extension
"%PHP%" -r "exit(extension_loaded('%1')?0:1);" >nul 2>&1
if errorlevel 1 set OPTS=%OPTS% -d extension=%1
exit /b 0
