@echo off
setlocal
chcp 65001 >nul
pushd "%~dp0" || exit /b 1
title KeMing v4.2
if not exist "runtime\php.exe" goto runtime_missing
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo -v >nul 2>&1
if errorlevel 1 goto runtime_missing
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo "tools\launch.php" %*
set "KMCODE=%ERRORLEVEL%"
if not "%KMCODE%"=="0" pause
popd
exit /b %KMCODE%

:runtime_missing
if exist "runtime\VC_redist.x64.exe" (
    echo 未检测到可运行的 PHP。可先双击“安装PHP依赖.bat”补齐系统运行库。
)

:offline
if exist "刻名首页.html" if exist "assets\home.css" (
    echo 正在打开刻名离线首页。
    start "" "%~dp0刻名首页.html"
    popd
    exit /b 0
)
if exist "随身体验馆.html" (
    echo 正在打开免 PHP 离线演示。
    start "" "%~dp0随身体验馆.html"
    popd
    exit /b 0
)
echo 找不到随身体验馆.html，请完整解压比赛包。
pause
popd
exit /b 1