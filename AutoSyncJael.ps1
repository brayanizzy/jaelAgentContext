# AutoSyncJael.ps1 - V1.1
# Script de synchronisation automatique pour Jael Agent
# Ce script assure que votre PC local est toujours en phase avec les modifications de Jael sur GitHub.

$repoPath = "c:\Users\contr\Documents"
$syncInterval = 300 # 5 minutes

# Configuration des couleurs
$clrInfo = "Cyan"
$clrOk = "Green"
$clrErr = "Red"
$clrGray = "Gray"

Clear-Host
Write-Host "==========================================" -ForegroundColor $clrInfo
Write-Host "   🧠 JAEL AUTO-SYNC - ACTIVÉ" -ForegroundColor $clrInfo
Write-Host "==========================================" -ForegroundColor $clrInfo
Write-Host "Dossier cible : $repoPath"
Write-Host "Intervalle : 每 $syncInterval secondes"
Write-Host "------------------------------------------"

while($true) {
    try {
        $currentTime = Get-Date -Format 'HH:mm:ss'
        Write-Host "[$currentTime] 🔍 Vérification des mises à jour..." -ForegroundColor $clrGray
        
        Set-Location $repoPath
        
        # 1. Vérifier si c'est un repo
        if (-not (Test-Path ".git")) {
            Write-Host "⚠️ Aucun dépôt Git détecté dans $repoPath. Tentative de clone ou init ?" -ForegroundColor $clrErr
            # Pour l'instant, on s'arrête là pour éviter des bêtises
            break
        }
        
        # 2. git fetch pour voir s'il y a du changement
        git fetch origin main | Out-Null
        
        # 3. git pull
        $pullResult = git pull origin main 2>&1
        
        if ($pullResult -match "Already up-to-date" -or $pullResult -match "Déjà à jour") {
            Write-Host "✅ Système parfaitement à jour." -ForegroundColor $clrOk
        } elseif ($LASTEXITCODE -eq 0) {
            Write-Host "📥 Changements récupérés avec succès !" -ForegroundColor $clrOk
            # Notification sonore optionnelle
            # [System.Media.SystemSounds]::Asterisk.Play()
        } else {
            Write-Host "❌ Erreur lors de la synchronisation : $pullResult" -ForegroundColor $clrErr
        }
        
    } catch {
        Write-Host "🆘 Erreur fatale : $_" -ForegroundColor $clrErr
    }
    
    Start-Sleep -Seconds $syncInterval
}
