@echo off
rem Runner di server: cari php.exe lalu jalankan impor target 2026.
setlocal

set "PHP_EXE="
for /f "delims=" %%p in ('dir /b /s /o:n C:\laragon\bin\php\php.exe 2^>nul') do set "PHP_EXE=%%p"
if not defined PHP_EXE (
    for /f "delims=" %%p in ('where php 2^>nul') do set "PHP_EXE=%%p"
)
if not defined PHP_EXE (
    echo [ERROR] php.exe tidak ditemukan di server. Jalankan "where php" manual.
    exit /b 1
)

echo PHP server: %PHP_EXE%
"%PHP_EXE%" "%~dp0_import_target_2026.php"
set "RC=%ERRORLEVEL%"

if not "%RC%"=="0" (
    echo [ERROR] Impor gagal dengan kode %RC%. File dibiarkan untuk diperiksa.
    exit /b %RC%
)

del "%~dp0_import_target_2026.php" >nul 2>nul
start "" /b cmd /c del "%~f0" >nul 2>nul
exit /b 0
