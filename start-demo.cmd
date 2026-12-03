@echo off
chcp 65001 >nul
title ReMarket 一鍵啟動
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\start-demo.ps1"
echo.
pause
