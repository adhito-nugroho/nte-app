@echo off
setlocal

:: =======================================================
:: Diagnostik DB server (read-only) untuk impor target 2026
:: =======================================================

set SERVER_USER=adit
set SERVER_IP=127.0.0.1
set SERVER_PORT=2222
set "REMOTE_APP=C:\laragon\www\website-cdk\nte-app"
set "REMOTE_APP_SLASH=C:/laragon/www/website-cdk/nte-app"
set "STAGE=%TEMP%\nte_diagnose"

echo ======================================================
echo  NTE ^| Diagnostik DB Server (read-only)
echo ======================================================
echo  Menampilkan kategori, jenis produk, penyuluh, dan
echo  target 2026 yang ada di server. Tidak mengubah data.
echo  Password SSH diminta DUA kali (upload + jalankan).
echo.
pause

if not exist "%STAGE%" mkdir "%STAGE%"
copy /y "%~dp0tools\diagnose-server.php" "%STAGE%\_diagnose_nte.php" >nul
copy /y "%~dp0tools\run-diagnose.bat" "%STAGE%\_diagnose_nte.bat" >nul

scp -P %SERVER_PORT% "%STAGE%\_diagnose_nte.php" "%STAGE%\_diagnose_nte.bat" %SERVER_USER%@%SERVER_IP%:%REMOTE_APP_SLASH%/

if errorlevel 1 (
    echo.
    echo [ERROR] Upload ke server gagal.
    pause
    exit /b 1
)

echo.
echo Menjalankan diagnostik di server...
ssh -p %SERVER_PORT% %SERVER_USER%@%SERVER_IP% "cd /d %REMOTE_APP% && _diagnose_nte.bat"

if errorlevel 1 (
    echo.
    echo [ERROR] Diagnostik gagal. Periksa pesan di atas.
    pause
    exit /b 1
)

echo.
pause
