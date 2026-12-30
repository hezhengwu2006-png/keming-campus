@echo off
setlocal EnableExtensions DisableDelayedExpansion
chcp 65001 >nul
pushd "%~dp0" || exit /b 1
title KeMing 4.2 Check
echo.
echo   刻名 4.2   /   赛前自检
echo   仅在这台电脑测试。请勿关掉窗口，通常需要十几秒。
echo.
echo   [1/5] PHP 和扩展
if not exist "runtime\php.exe" goto missing
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo -r "exit((extension_loaded('gd') && extension_loaded('mbstring') && extension_loaded('fileinfo')) ? 0 : 1);" >nul 2>&1
if errorlevel 1 goto missing
echo   [2/5] 首页、工作台及双面预览
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo "tools\launch.php" --check
if errorlevel 1 goto failed
echo   [3/5] 局域网大屏、手机与入场码
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo "lan\launch.php" --check
if errorlevel 1 goto failed
echo   [4/5] 图片、模板和备用页面
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo "tests\stage.php"
if errorlevel 1 goto failed
"runtime\php.exe" -n "tools\build_home.php" --check
if errorlevel 1 goto failed
"runtime\php.exe" -n "tools\build_hologram.php" --check
if errorlevel 1 goto failed
echo   [5/5] 星际校园课堂反馈、搭子与名片实验室
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=mbstring "tests\campus.php"
if errorlevel 1 goto failed
"runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo "tests\lab.php"
if errorlevel 1 goto failed
if /I "%~1"=="--full" (
   "runtime\php.exe" -n -d "extension_dir=runtime\ext" -d extension=gd -d extension=mbstring -d extension=fileinfo "tools\check_cards.php" --full
   if errorlevel 1 goto failed
)
echo.
echo   检查通过。接下来请在现场用一台真实手机连入和电脑相同的网络并扫码。
echo   看到星光点亮，即可确认两台设备之间能够互访。
set "KMCODE=0"
goto done
:missing
echo   没有检测到完整的内置运行环境。请完整解压比赛包。
echo   若缺少 VC 运行库，可按需双击“安装PHP依赖.bat”按照提示操作。
:failed
echo.
echo   检查未通过。保留上方提示。应急时可双击“开始无PHP演示.bat”。
set "KMCODE=1"
:done
if /I not "%~1"=="--quiet" if /I not "%~2"=="--quiet" pause
popd
exit /b %KMCODE%
