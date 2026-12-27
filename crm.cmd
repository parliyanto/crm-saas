@echo off
rem Menjalankan perintah artisan dengan PHP 8.4 di folder .tools (bukan PHP 8.2 dari XAMPP).
rem Contoh: crm serve   ^|   crm test --parallel
"%~dp0.tools\php\php.exe" "%~dp0artisan" %*
