$token = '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'
$repo = 'brayanizzy/jaelAgentContext'
$path = 'RAPPORT_GLOBAL.md'

Write-Host "Téléchargement de la mémoire depuis GitHub..." -ForegroundColor Cyan

try {
    $response = Invoke-RestMethod -Uri "https://api.github.com/repos/$repo/contents/$path" -Headers @{Authorization="token $token"}
    $content = [System.Text.Encoding]::UTF8.GetString([System.Convert]::FromBase64String($response.content))
    
    [IO.File]::WriteAllText('c:\Users\contr\Documents\RAPPORT_GLOBAL.md', $content)
    Write-Host "VOTRE RAPPORT GLOBAL A ETE MIS A JOUR (Synchronisé avec Jael sur Telegram) ! ✅" -ForegroundColor Green
} catch {
    Write-Host "Erreur lors de la synchronisation : $_" -ForegroundColor Red
}

Write-Host "Appuyez sur une touche pour fermer..."
$null = $Host.UI.RawUI.ReadKey("NoEcho,IncludeKeyDown")
