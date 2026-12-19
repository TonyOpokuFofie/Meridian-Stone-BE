@echo off
set "APIFILE="
for /f "delims=" %%F in ('where /r "%~dp0." index.php 2^>nul') do if not defined APIFILE set "APIFILE=%%F"
if not defined APIFILE goto noproject
for %%A in ("%APIFILE%") do set "APIDIR=%%~dpA"
for %%A in ("%APIDIR%..") do set "ROOT=%%~fA\"
set "PHP="
for %%P in ("C:\xampp\php\php.exe" "C:\Users\trega\Desktop\VS Code\php\php.exe" "C:\Users\trega\Desktop\VS Code\xampp\php\php.exe") do if not defined PHP if exist %%P set "PHP=%%~P"
if not defined PHP for /f "delims=" %%F in ('where php.exe 2^>nul') do if not defined PHP set "PHP=%%F"
if not defined PHP echo Searching for PHP, please wait...
if not defined PHP for /f "delims=" %%F in ('where /r "%USERPROFILE%\Desktop" php.exe 2^>nul') do if not defined PHP set "PHP=%%F"
if not defined PHP if exist "C:\xampp" for /f "delims=" %%F in ('where /r "C:\xampp" php.exe 2^>nul') do if not defined PHP set "PHP=%%F"
if not defined PHP goto nophp
"%PHP%" -v >nul 2>&1 || goto nophp
echo Using PHP: %PHP%
echo Project folder: %ROOT%
if not exist "%ROOT%website" echo WARNING: no website folder found in the project folder.
if not exist "%ROOT%admin" echo WARNING: no admin folder found in the project folder.
echo Starting Meridian ^& Stone. Keep the three black windows open.
start "API (port 8000)" cmd /k ""%PHP%" -S localhost:8000 -t "%ROOT%api" "%ROOT%api\index.php""
start "Website (port 8080)" cmd /k ""%PHP%" -S localhost:8080 -t "%ROOT%website""
start "Admin (port 8081)" cmd /k ""%PHP%" -S localhost:8081 -t "%ROOT%admin""
timeout /t 3 >nul
start http://localhost:8080
start http://localhost:8081/admin.html
goto :eof

:noproject
echo.
echo Could not find api\index.php anywhere under the folder this file is in:
echo   %~dp0
echo.
echo That folder contains:
dir /b "%~dp0"
echo.
echo If you do not see a folder called api in that list, the project was not
echo extracted properly. Right-click the zip file, choose Extract All, and run
echo start.bat from the extracted folder, not from inside the zip.
echo.
pause
goto :eof

:nophp
echo.
echo PHP was not found on this computer.
echo Install XAMPP from https://www.apachefriends.org (keep the default folder C:\xampp),
echo then run this file again.
echo.
pause
