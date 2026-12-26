@echo off
setlocal
set PYTHONUTF8=1
python -B "%~dp0verificar.py" %*
exit /b %errorlevel%
