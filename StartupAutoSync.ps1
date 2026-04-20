# StartupAutoSync.ps1
# Ce script lance AutoSyncJael.ps1 en arrière-plan au démarrage de Windows.

$scriptPath = "c:\Users\contr\Documents\AutoSyncJael.ps1"

if (Test-Path $scriptPath) {
    # Lance le script dans une nouvelle fenêtre Powershell réduite
    Start-Process powershell.exe -ArgumentList "-WindowStyle Minimized -File `"$scriptPath`"" -WorkingDirectory "c:\Users\contr\Documents"
    Write-Host "✅ Jael Auto-Sync lancé en arrière-plan !" -ForegroundColor Green
} else {
    Write-Host "❌ Script introuvable à l'adresse : $scriptPath" -ForegroundColor Red
}
