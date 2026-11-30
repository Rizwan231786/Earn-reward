@echo off
rem Connects this PC to your store and adds the tools to Claude Desktop (backs up its config and asks first).
cd /d "%~dp0"
if not exist ".venv\Scripts\python.exe" (echo Run install.bat first. & pause & exit /b 1)
".venv\Scripts\python.exe" scripts\connect.py
pause
