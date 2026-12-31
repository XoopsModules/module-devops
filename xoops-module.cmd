@echo off
rem Drag the folder of your module onto this file, or double-click it. Nothing to install here.
setlocal
set "PHP="
for %%V in (80400 80200) do (
  for /f "delims=" %%P in ('where php 2^>nul') do call :try %%V "%%P"
  for /d %%D in (C:\wamp64\bin\php\php8.* C:\wamp\bin\php\php8.* C:\laragon\bin\php\php-8.*) do call :try %%V "%%D\php.exe"
  call :try %%V "C:\xampp\php\php.exe"
)
if not defined PHP (
  echo PHP 8.2 or newer is needed, better PHP 8.4. It was not found on this computer.
  pause
  exit /b 1
)
"%PHP%" "%~dp0bin\xoops-module.php" %*
set "CODE=%ERRORLEVEL%"
if "%~2"=="" pause
exit /b %CODE%

:try
if defined PHP exit /b
if not exist "%~2" exit /b
"%~2" -r "exit(PHP_VERSION_ID >= %1 ? 0 : 1);" >nul 2>&1 && set "PHP=%~2"
exit /b
