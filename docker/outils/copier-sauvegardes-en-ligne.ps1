# LA COPIE HORS DU SERVEUR : prend les sauvegardes du site en ligne et les range dans OneDrive.
# Windows lance ce fichier tout seul (voir docs/25-mise-en-ligne.md).
# Les sauvegardes restent chiffrées : ce fichier ne connaît pas leur mot de passe.
param(
    [string]$Dossier = (Join-Path $env:OneDrive 'PharmaCare-Sauvegardes-En-Ligne'),
    [string]$Serveur = 'medical.pharma-cares.com',
    # Après ce nombre de jours sans nouvelle copie, Windows prévient.
    [int]$JoursAvantAlerte = 2,
    [switch]$Installer
)
$ErrorActionPreference = 'Stop'
$modele = '^pharmacare-(\d{8}-\d{6})(-manuelle|-avant-restauration)?\.sauvegarde$'
$cles = Join-Path $env:USERPROFILE '.ssh'
$carnet = Join-Path $Dossier 'carnet.txt'

# Écrit une ligne dans le carnet. On garde les 300 dernières.
function Write-Carnet([string]$Ligne) {
    $lignes = @()
    if (Test-Path $carnet) { $lignes = @(Get-Content $carnet -Encoding UTF8 -Tail 299) }
    $lignes + ('{0:dd/MM/yyyy HH:mm}  {1}' -f (Get-Date), $Ligne) | Set-Content $carnet -Encoding UTF8
}

# Montre un message de Windows, en bas à droite.
function Show-Alerte([string]$Texte) {
    $null = [Windows.UI.Notifications.ToastNotificationManager, Windows.UI.Notifications, ContentType = WindowsRuntime]
    $message = [Windows.UI.Notifications.ToastNotificationManager]::GetTemplateContent('ToastText02')
    $cases = $message.GetElementsByTagName('text')
    $null = $cases.Item(0).AppendChild($message.CreateTextNode('PharmaCare : sauvegardes en ligne'))
    $null = $cases.Item(1).AppendChild($message.CreateTextNode($Texte))
    $nom = '{1AC14E77-02E7-4E5D-B744-2EB1AE5198B7}\WindowsPowerShell\v1.0\powershell.exe'
    [Windows.UI.Notifications.ToastNotificationManager]::CreateToastNotifier($nom).Show([Windows.UI.Notifications.ToastNotification]::new($message))
}

# Pose une demande au serveur. La réponse va dans un fichier, octet par octet.
function Invoke-Serveur([string]$Demande, [string]$Sortie) {
    $erreurs = [IO.Path]::GetTempFileName()
    try {
        $choix = @('-4', '-T', '-n', '-i', "`"$cles\pharmacare_sauvegardes`"", '-o', 'IdentitiesOnly=yes', '-o', 'BatchMode=yes',
            '-o', "UserKnownHostsFile=`"$cles\pharmacare_serveur`"", '-o', 'HostKeyAlias=pharmacare-en-ligne', '-o', 'StrictHostKeyChecking=yes',
            '-o', 'ConnectTimeout=20', '-o', 'ServerAliveInterval=15', "pharmacare-copie@$Serveur", "`"$Demande`"")
        $ssh = Start-Process "$env:SystemRoot\System32\OpenSSH\ssh.exe" $choix -NoNewWindow -Wait -PassThru -RedirectStandardOutput $Sortie -RedirectStandardError $erreurs
        if ($ssh.ExitCode -ne 0) { throw "le serveur ne répond pas ($((Get-Content $erreurs -TotalCount 1)))" }
    } finally { Remove-Item $erreurs -ErrorAction SilentlyContinue }
}

# L'heure écrite dans le nom de la copie (heure universelle).
function Get-Heure([string]$Nom) {
    [datetime]::ParseExact([regex]::Match($Nom, $modele).Groups[1].Value, 'yyyyMMdd-HHmmss', [cultureinfo]::InvariantCulture)
}

# Choisit les copies à garder, comme le serveur : tout pendant 2 jours, une par jour pendant 30 jours,
# une par mois pendant 12 mois. Une copie déjà ici passe avant celle du serveur : il ne remplace pas le passé.
function Select-Copies([string[]]$Noms, [string[]]$DejaIci) {
    $maintenant = (Get-Date).ToUniversalTime(); $jours = @{}; $mois = @{}; $premiere = $true
    $ordre = @{ Expression = { $DejaIci -contains $_ }; Descending = $true }, @{ Expression = { Get-Heure $_ }; Descending = $true }
    foreach ($nom in ($Noms | Sort-Object $ordre)) {
        $heure = Get-Heure $nom; $jour = $heure.ToString('yyyyMMdd'); $unMois = $heure.ToString('yyyyMM')
        if ($premiere -or $nom -match '-(manuelle|avant-restauration)\.' -or $heure -ge $maintenant.AddHours(-48) -or
            (-not $jours[$jour] -and $heure -ge $maintenant.AddDays(-30)) -or
            (-not $mois[$unMois] -and $heure -ge $maintenant.AddMonths(-12))) { $nom }
        $premiere = $false; $jours[$jour] = $true; $mois[$unMois] = $true
    }
}

# Les noms des copies déjà rangées ici.
function Get-CopiesIci { Get-ChildItem $Dossier -File | Where-Object Name -Match $modele | ForEach-Object Name }

# « -Installer » : Windows lancera ce fichier à l'ouverture de la session, puis toutes les 4 heures.
if ($Installer) {
    $action = New-ScheduledTaskAction -Execute "$env:SystemRoot\System32\conhost.exe" -Argument "--headless powershell.exe -NoProfile -NonInteractive -ExecutionPolicy RemoteSigned -File `"$PSCommandPath`""
    $ouverture = New-ScheduledTaskTrigger -AtLogOn -User "$env:USERDOMAIN\$env:USERNAME"
    # Deux minutes, le temps que le Wi-Fi arrive.
    $ouverture.Delay = 'PT2M'
    $souvent = New-ScheduledTaskTrigger -Once -At (Get-Date).Date.AddMinutes(40) -RepetitionInterval (New-TimeSpan -Hours 4)
    $reglages = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Hours 1) -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 10)
    $null = Register-ScheduledTask 'PharmaCare - copie des sauvegardes en ligne' -Action $action -Trigger $ouverture, $souvent -Settings $reglages -Description 'Copie dans OneDrive les sauvegardes chiffrées du site en ligne.' -Force
    'Tâche créée.'
    exit 0
}

$null = New-Item -ItemType Directory -Force $Dossier
$brouillon = Join-Path $Dossier 'copie.en-cours'
$probleme = $null
try {
    Invoke-Serveur 'liste' $brouillon
    $enLigne = @{}
    foreach ($ligne in Get-Content $brouillon) {
        $empreinte, $nom = $ligne -split '\s+', 2
        if ($empreinte -match '^[0-9a-f]{64}$' -and $nom -match $modele) { $enLigne[$nom] = $empreinte }
    }
    if ($enLigne.Count -eq 0) { throw 'le serveur ne montre aucune sauvegarde' }

    $ici = @(Get-CopiesIci)
    $aGarder = @(Select-Copies (@($enLigne.Keys) + $ici | Sort-Object -Unique) $ici)
    $prises = 0
    foreach ($nom in $aGarder | Where-Object { $ici -notcontains $_ } | Sort-Object) {
        Invoke-Serveur "prendre $nom" $brouillon
        # Le fichier est rangé seulement s'il est arrivé entier.
        if ((Get-FileHash $brouillon -Algorithm SHA256).Hash -ne $enLigne[$nom]) { throw "la copie $nom est arrivée abîmée" }
        Move-Item $brouillon (Join-Path $Dossier $nom)
        $prises++
    }
    # Les vieilles copies partent seulement après l'arrivée des nouvelles.
    $vieilles = @($ici | Where-Object { $aGarder -notcontains $_ })
    $vieilles | ForEach-Object { Remove-Item (Join-Path $Dossier $_) }
    Write-Carnet "Bon : $prises nouvelle(s), $($vieilles.Count) vieille(s) effacée(s), $(@(Get-CopiesIci).Count) en tout."
} catch {
    $probleme = $_.Exception.Message
    Write-Carnet "Raté : $probleme"
} finally {
    Remove-Item $brouillon -ErrorAction SilentlyContinue
}

# Trop longtemps sans nouvelle copie : on prévient.
$derniere = Get-CopiesIci | ForEach-Object { Get-Heure $_ } | Sort-Object | Select-Object -Last 1
if (-not $derniere -or $derniere -lt (Get-Date).ToUniversalTime().AddDays(-$JoursAvantAlerte)) {
    Write-Carnet "Alerte : aucune copie depuis $JoursAvantAlerte jours."
    Show-Alerte "Aucune copie depuis $JoursAvantAlerte jours. Vérifiez Internet, puis le site en ligne."
}
if ($probleme) { exit 1 }
