@echo off
setlocal
chcp 65001 >nul
if exist "%~dp0刻名首页.html" if exist "%~dp0assets\home.css" (
    start "" "%~dp0刻名首页.html"
    exit /b 0
)
if exist "%~dp0offline\index.html" (
    start "" "%~dp0offline\index.html"
    exit /b 0
)
if exist "%~dp0随身体验馆.html" (
    start "" "%~dp0随身体验馆.html"
    exit /b 0
)
echo 没有找到离线网页，请先完整解压。
pause
exit /b 1
