@echo off
setlocal enabledelayedexpansion

:: =======================================================
:: Selaraskan TARGET PENYULUH 2026 ke DATABASE SERVER
:: (via SSH + SCP, memakai config.php milik server)
:: =======================================================

set SERVER_USER=adit
set SERVER_IP=127.0.0.1
set SERVER_PORT=2222
set "REMOTE_APP=C:\laragon\www\website-cdk\nte-app"
set "REMOTE_APP_SLASH=C:/laragon/www/website-cdk/nte-app"
set "STAGE=%TEMP%\nte_realign_target"

echo ======================================================
echo  NTE ^| Selaraskan Target Penyuluh 2026 di Server
echo ======================================================
echo  Data    : 93 baris, 18 penyuluh
echo  Total   : Rp153.471.498.055
echo  Database: db_nte di server (dibaca dari config.php server)
echo  Backup  : C:\laragon\backups\server_target_2026_before_realign_*.sql
echo.
echo  SEMUA target 2026 di server akan DIGANTI.
echo  Tahun lain tidak disentuh.
echo.

set "SKIP_CONFIRM="
if /i "%~1"=="/y" set "SKIP_CONFIRM=1"

if not defined SKIP_CONFIRM (
    set "lanjut="
    set /p lanjut="Lanjutkan? (y/N): "
    if /i not "!lanjut!"=="y" (
        echo Dibatalkan.
        exit /b 0
    )
)

echo.
echo [1/3] Menyiapkan dan mengunggah skrip ke server...
if not exist "%STAGE%" mkdir "%STAGE%"

copy /y "%~dp0tools\realign-target-2026-server.php" "%STAGE%\_realign_target_2026.php" >nul
copy /y "%~dp0sql\target_penyuluh_2026.json" "%STAGE%\_target_penyuluh_2026.json" >nul
copy /y "%~dp0tools\run-realign-target.bat" "%STAGE%\_run-realign-target.bat" >nul

scp -P %SERVER_PORT% "%STAGE%\_realign_target_2026.php" "%STAGE%\_target_penyuluh_2026.json" "%STAGE%\_run-realign-target.bat" %SERVER_USER%@%SERVER_IP%:%REMOTE_APP_SLASH%/

if errorlevel 1 (
    echo.
    echo [ERROR] Upload ke server gagal. Periksa password SSH dan koneksi.
    exit /b 1
)

echo.
echo [2/3] Menjalankan penyelarasan di server...
ssh -p %SERVER_PORT% %SERVER_USER%@%SERVER_IP% "cd /d %REMOTE_APP% && _run-realign-target.bat"

if errorlevel 1 (
    echo.
    echo [ERROR] Penyelarasan di server gagal. Periksa pesan di atas.
    echo File skrip dibiarkan di server untuk diperiksa ulang.
    exit /b 1
)

echo.
echo [3/3] Selesai. Buka Dashboard di server dan cek target penyuluh 2026.
echo  Total yang benar: Rp153.471.498.055
echo.
exit /b 0
