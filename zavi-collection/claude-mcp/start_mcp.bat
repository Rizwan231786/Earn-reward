@echo off
rem Starts the MCP server on stdio. Claude Desktop starts it automatically - run this only to troubleshoot.
cd /d "%~dp0"
if not exist ".venv\Scripts\python.exe" (echo Run install.bat first. & pause & exit /b 1)
set PYTHONIOENCODING=utf-8
".venv\Scripts\python.exe" -m zavi_mcp.server %*
