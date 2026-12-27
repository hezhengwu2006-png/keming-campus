@echo off
setlocal EnableExtensions DisableDelayedExpansion
chcp 65001 >nul
pushd "%~dp0" || exit /b 1
title KeMing 4.0 Rehearsal
echo.
echo   刻名   /   本机同屏彩排
echo   单独启动时仅限这台电脑。若已有会场运行，则打开原会场的彩排视图。
if not exist "runtime\php.exe" goto missing
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo -r "exit((extension_loaded('gd') && extension_loaded('mbstring') && extension_loaded('fileinfo')) ? 0 : 1);" >nul 2>&1
if errorlevel 1 goto missing
if not exist "lan\launch.php" goto missing
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo "lan\launch.php" --local --rehearse %*
set "KMCODE=%ERRORLEVEL%"
if not "%KMCODE%"=="0" goto failed
popd
exit /b 0
:missing
echo.
echo   无法使用内置 PHP，请先完整解压，再运行“赛前自检.bat”。
echo   缺少 VC 运行库时可使用“安装PHP依赖.bat”。离线名片可直接打开 offline\index.html。
set "KMCODE=1"
:failed
if /I "%~1"=="--check" goto done
if /I "%~1"=="--no-browser" goto done
echo   按任意键打开免 PHP 的离线名片工作台。此模式不开放手机扫码。
pause >nul
if exist "offline\index.html" start "" "%~dp0offline\index.html"
:done
popd
exit /b %KMCODE%
