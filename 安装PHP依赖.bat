@echo off
setlocal
chcp 65001 >nul
pushd "%~dp0" || exit /b 1
title 安装刻名 PHP 运行依赖
if not exist "runtime\VC_redist.x64.exe" (
    echo 找不到 Microsoft Visual C++ x64 安装包，请确认已完整解压比赛包。
    pause
    popd
    exit /b 1
)
echo.
echo 即将打开 Microsoft Visual C++ 2015-2022 x64 运行库安装程序。
echo 如果系统弹出管理员确认，请选择“是”。
echo 安装完成后，再双击“一键打开刻名.bat”。
echo.
start /wait "" "%~dp0runtime\VC_redist.x64.exe"
set "KMCODE=%ERRORLEVEL%"
echo.
if "%KMCODE%"=="0" echo 运行库安装程序已完成。
if "%KMCODE%"=="3010" echo 运行库已安装，系统提示重启后请按提示重启电脑。
if not "%KMCODE%"=="0" if not "%KMCODE%"=="3010" echo 安装程序返回代码 %KMCODE%，可以先使用免 PHP 离线演示。
pause
popd
exit /b %KMCODE%