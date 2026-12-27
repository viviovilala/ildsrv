# Temporary authenticated admin test. Creates a throwaway superadmin, verifies
# login + protected CRUD list pages, then removes the principal and temp files.
$ErrorActionPreference = 'Stop'
$php = 'C:\laragon\bin\php\php-8.4.12-nts-Win32-vs17-x64\php.exe'
$base = 'http://127.0.0.1:8081'
$tmp = Join-Path $env:TEMP ('jdih_e2e_admin_' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Force -Path $tmp | Out-Null
$cookie = Join-Path $tmp 'cookies.txt'
$sqlFile = Join-Path $tmp 'create.sql'
$loginHtml = Join-Path $tmp 'login.html'

$pw = [guid]::NewGuid().ToString('N') + 'Aa1!'
$hash = (& $php -r "echo password_hash('$pw', PASSWORD_BCRYPT);").Trim()
$uname = 'e2e_admin_' + ([guid]::NewGuid().ToString('N').Substring(0, 8))

$sql = @"
WITH u AS (
  INSERT INTO public."user"(username,auth_key,password_hash,email,status,created_at,updated_at)
  VALUES (:'uname', md5(random()::text), :'hash', :'uname'||'@test.invalid', 10,
          extract(epoch from now())::bigint, extract(epoch from now())::bigint)
  RETURNING id
)
INSERT INTO public.auth_assignment(item_name,user_id,created_at)
SELECT 'superadmin', u.id::text, extract(epoch from now())::bigint FROM u
RETURNING user_id;
"@
[System.IO.File]::WriteAllText($sqlFile, $sql, (New-Object System.Text.UTF8Encoding($false)))

$created = docker cp $sqlFile jdih-e2e-postgres-1:/tmp/create_admin.sql 2>&1
$uid = docker exec jdih-e2e-postgres-1 psql -U ildis -d siridum -v ON_ERROR_STOP=1 -v uname="$uname" -v hash="$hash" -tA -f /tmp/create_admin.sql 2>&1
$uid = ([regex]::Match((($uid -join ' ') -replace '\s+',' '), '\d+').Value)
Write-Output ("created_user_id=" + $uid)

try {
    curl.exe -s -c $cookie "$base/backend/site/login" -o $loginHtml | Out-Null
    $html = Get-Content -Raw $loginHtml
    $m = [regex]::Match($html, 'name="_csrf-backend"\s+value="([^"]+)"')
    if (-not $m.Success) { $m = [regex]::Match($html, 'name="_csrf-backend" value="([^"]+)"') }
    $csrf = $m.Groups[1].Value
    if (-not $csrf) { throw 'csrf_token_not_found' }

    $post = curl.exe -s -b $cookie -c $cookie -o (Join-Path $tmp 'post.html') -w "%{http_code} %{redirect_url}" `
        --data-urlencode "_csrf-backend=$csrf" `
        --data-urlencode "LoginForm[username]=$uname" `
        --data-urlencode "LoginForm[password]=$pw" `
        --data-urlencode "LoginForm[rememberMe]=1" `
        "$base/backend/site/login"
    Write-Output ("login_post=" + $post)

    $pages = @('/backend/site/index','/backend/peraturan/index','/backend/catatan-verifikasi/index','/backend/user/index','/backend/berita/index')
    foreach ($p in $pages) {
        $r = curl.exe -s -b $cookie -o (Join-Path $tmp 'page.html') -w "%{http_code} %{size_download}" "$base$p"
        Write-Output ("page $p -> $r")
    }
    # Confirm an authenticated-only marker and real rows.
    $d = curl.exe -s -b $cookie "$base/backend/peraturan/index"
    Write-Output ("peraturan has rows: " + [bool]($d | Select-String -Pattern '/backend/peraturan/view|peraturan/update' -Quiet))
    Write-Output ("peraturan has logout: " + [bool]($d | Select-String -Pattern 'logout|Keluar' -Quiet))
}
finally {
    if ($uid) {
        $delSql = "DELETE FROM public.auth_assignment WHERE user_id = '$uid'; DELETE FROM public.`"user`" WHERE id = $uid;"
        docker exec jdih-e2e-postgres-1 psql -U ildis -d siridum -c $delSql 2>&1 | Out-Null
    }
    Remove-Item -Recurse -Force $tmp -ErrorAction SilentlyContinue
    Write-Output 'cleanup=done'
}
