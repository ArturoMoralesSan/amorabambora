# Arma hosting\amorabambora.zip y hosting\amorabambora.sql, listos para subir.
# Uso: clic derecho > Ejecutar con PowerShell (con MySQL de Laragon encendido).
param(
    [string]$Php = 'C:\laragon\bin\php\php-8.5.7-nts-Win32-vs17-x64',
    [string]$Mysql = 'C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin'
)
$ErrorActionPreference = 'Stop'
$env:PATH = "$Php;$env:PATH"
Set-Location $PSScriptRoot

function Confirm-Ok($step) { if ($LASTEXITCODE -ne 0) { throw "Falló: $step" } }

npm run build; Confirm-Ok 'compilar el sitio'
if (Test-Path public\hot) { throw 'Detén "npm run dev" antes de empaquetar.' }

$out = Join-Path $PSScriptRoot 'hosting'
$tmp = Join-Path $out 'tmp'
if (Test-Path $tmp) { Remove-Item -Recurse -Force $tmp }
New-Item -ItemType Directory -Force $tmp | Out-Null

foreach ($dir in 'app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources\views', 'routes') {
    robocopy $dir (Join-Path $tmp $dir) /E /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "No se pudo copiar $dir" }
}
Copy-Item artisan, composer.json, composer.lock, .htaccess $tmp
Remove-Item (Join-Path $tmp 'bootstrap\cache\*.php') -ErrorAction Ignore
foreach ($dir in 'app\private', 'framework\cache\data', 'framework\sessions', 'framework\views', 'logs') {
    $path = Join-Path $tmp "storage\$dir"
    New-Item -ItemType Directory -Force $path | Out-Null
    Set-Content (Join-Path $path '.gitignore') "*`n!.gitignore"
}

# Dependencias sin las herramientas de desarrollo.
composer install --no-dev --optimize-autoloader --no-interaction --working-dir=$tmp; Confirm-Ok 'instalar dependencias'

# La plantilla no lleva contraseñas: se llena en el hosting.
$key = php artisan key:generate --show; Confirm-Ok 'crear la clave'
$conf = [IO.File]::ReadAllText((Join-Path $PSScriptRoot '.env.example'))
$conf = $conf -replace '(?m)^APP_ENV=.*$', 'APP_ENV=production' -replace '(?m)^APP_DEBUG=.*$', 'APP_DEBUG=false' `
    -replace '(?m)^APP_KEY=.*$', "APP_KEY=$key" -replace '(?m)^APP_URL=.*$', 'APP_URL=https://TU-DOMINIO.com' `
    -replace '(?m)^LOG_LEVEL=.*$', 'LOG_LEVEL=warning' -replace '(?m)^DB_HOST=.*$', 'DB_HOST=localhost' `
    -replace '(?m)^DB_DATABASE=.*$', 'DB_DATABASE=' -replace '(?m)^DB_USERNAME=.*$', 'DB_USERNAME='
[IO.File]::WriteAllText((Join-Path $tmp '.env.produccion'), $conf)

$zip = Join-Path $out 'amorabambora.zip'
if (Test-Path $zip) { Remove-Item $zip }
& "$env:SystemRoot\System32\tar.exe" -a -c -f $zip -C $tmp .; Confirm-Ok 'crear el zip'
Remove-Item -Recurse -Force $tmp

& "$Mysql\mysqldump.exe" -uroot --no-tablespaces --set-gtid-purged=OFF --skip-comments --default-character-set=utf8mb4 "--result-file=$out\amorabambora.sql" amorabambora
Confirm-Ok 'exportar la base'
Write-Host "Listo: $zip y $out\amorabambora.sql"
