@echo off
setlocal

:: =======================================================
:: Impor target 2026 ke DATABASE SERVER (via SSH + SCP)
:: Server memakai config.php-nya sendiri (db_nte).
:: Data target yang dikirim: 18 penyuluh, 75 baris.
:: =======================================================

set SERVER_USER=adit
set SERVER_IP=127.0.0.1
set SERVER_PORT=2222
set "REMOTE_APP=C:\laragon\www\website-cdk\nte-app"
set "REMOTE_APP_SLASH=C:/laragon/www/website-cdk/nte-app"
set "STAGE=%TEMP%\nte_upload_target"

echo ======================================================
echo  NTE ^| Impor Target 2026 ke DATABASE SERVER
echo ======================================================
echo  Data    : 18 penyuluh, 75 baris target (matriks 2026)
echo  Database: db_nte di server (dibaca dari config.php server)
echo  Backup  : C:\laragon\backups\server_target_2026_before_import_*.sql
echo.
echo  Target 2026 lama untuk 18 penyuluh itu akan DIGANTI.
echo  Password SSH akun %SERVER_USER% diminta DUA kali
echo  (1x upload skrip, 1x menjalankan impor).
echo.
set /p lanjut="Lanjutkan? (y/N): "
if /i not "%lanjut%"=="y" (
    echo Dibatalkan.
    pause
    exit /b 0
)

echo.
echo [1/3] Menyiapkan dan mengunggah skrip ke server...
if not exist "%STAGE%" mkdir "%STAGE%"
copy /y "%~dp0tools\target2026-server-import.php" "%STAGE%\_import_target_2026.php" >nul
copy /y "%~dp0tools\run-import-target.bat" "%STAGE%\_run-import-target.bat" >nul

scp -P %SERVER_PORT% "%STAGE%\_import_target_2026.php" "%STAGE%\_run-import-target.bat" %SERVER_USER%@%SERVER_IP%:%REMOTE_APP_SLASH%/

if errorlevel 1 (
    echo.
    echo [ERROR] Upload ke server gagal. Periksa password SSH dan koneksi.
    pause
    exit /b 1
)

echo.
echo [2/3] Menjalankan impor di server...
ssh -p %SERVER_PORT% %SERVER_USER%@%SERVER_IP% "cd /d %REMOTE_APP% && _run-import-target.bat"

if errorlevel 1 (
    echo.
    echo [ERROR] Impor di server gagal. Periksa pesan di atas.
    pause
    exit /b 1
)

echo.
echo [3/3] Selesai. Buka aplikasi di server lalu cek menu Target tahun 2026.
echo.
pause
