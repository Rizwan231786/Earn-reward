@echo off
setlocal EnableExtensions EnableDelayedExpansion
title ZAVI COLLECTION - Claude Desktop tools installer
cd /d "%~dp0"
echo ================================================================
echo   ZAVI COLLECTION - Claude Desktop (MCP) installer
echo ================================================================

rem ---- 1. Python ----------------------------------------------------
set "PY="
where py >nul 2>&1 && (py -3.12 -c "import sys" >nul 2>&1 && set "PY=py -3.12")
if not defined PY (where py >nul 2>&1 && (py -3 -c "import sys; assert sys.version_info>=(3,10)" >nul 2>&1 && set "PY=py -3"))
if not defined PY (where python >nul 2>&1 && (python -c "import sys; assert sys.version_info>=(3,10)" >nul 2>&1 && set "PY=python"))
if not defined PY (
  echo [X] Python 3.10+ not found. Install Python 3.12 from https://www.python.org/downloads/
  echo     ^(tick "Add python.exe to PATH"^) or run:  winget install -e --id Python.Python.3.12
  pause & exit /b 1
)
for /f "delims=" %%v in ('%PY% -c "import sys;print(sys.version.split()[0])"') do echo [OK] Python %%v  ^(%PY%^)

rem ---- 2. Virtual environment + dependencies ------------------------
if not exist ".venv\Scripts\python.exe" (
  echo Creating virtual environment...
  %PY% -m venv .venv || (echo [X] venv creation failed & pause & exit /b 1)
)
set "VPY=%~dp0.venv\Scripts\python.exe"
"%VPY%" -m pip install --upgrade pip >nul
echo Installing dependencies...
"%VPY%" -m pip install -e ".[dev]" || (echo [X] pip install failed & pause & exit /b 1)
"%VPY%" -c "import zavi_mcp.server" || (echo [X] the MCP server could not be loaded & pause & exit /b 1)
echo [OK] MCP server installed.

rem ---- 3. Connect to the store + Claude Desktop ----------------------
echo.
echo Next: in your store open  Admin ^> Settings ^> Claude Desktop  and click "Create connection token".
set /p ANS="Connect to your store now? [Y/n]: "
if /i not "!ANS!"=="n" "%VPY%" scripts\connect.py
echo.
echo When it says Done: fully quit Claude Desktop (tray icon ^> Quit) and open it again.
pause
