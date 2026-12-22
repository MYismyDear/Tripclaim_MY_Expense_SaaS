# TripClaim MY — Windows Production MySQL Backup Script
# Schedule via Windows Task Scheduler (daily). Never store DB passwords in this file; read from .env or secure credential store.

param(
    [string]$BackupDir = "D:\Backups\TripClaim_MY",
    [string]$MysqlDumpExe = "C:\xampp\mysql\bin\mysqldump.exe",
    [string]$DbName = "tripclaim_my",
    [string]$DbUser = "tripclaim_backup"
)

$ErrorActionPreference = "Stop"
if (-not (Test-Path $BackupDir)) {
    New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null
}

$Timestamp = (Get-Date).ToUniversalTime().ToString("yyyyMMdd_HHmmss")
$SqlOut = Join-Path $BackupDir ("tripclaim_my_" + $Timestamp + ".sql")
$ZipOut = $SqlOut + ".zip"

# Expect MYSQL_PWD set in secure task environment
& $MysqlDumpExe --single-transaction --routines --triggers --user=$DbUser $DbName > $SqlOut
Compress-Archive -Path $SqlOut -DestinationPath $ZipOut -Force
Remove-Item $SqlOut -Force

# Retain 30 days of backups locally
Get-ChildItem -Path $BackupDir -Filter "*.zip" | Where-Object { $_.LastWriteTime -lt (Get-Date).AddDays(-30) } | Remove-Item -Force
Write-Output ("Backup created: " + $ZipOut)
