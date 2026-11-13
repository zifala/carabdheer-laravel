<?php

declare(strict_types=1);

$rule = fn (string $code, string $category, string $severity, string $target, string $match, string $pattern): array => compact('code', 'category', 'severity', 'target', 'match', 'pattern');

$words = fn (string $prefix, string $category, string $severity, string $target, array $patterns): array => array_map(
    fn (string $pattern): array => $rule($prefix.'-'.trim(preg_replace('/[^a-z0-9]+/', '-', $pattern) ?? '', '-'), $category, $severity, $target, 'word', $pattern),
    $patterns,
);

return [
    $rule('sqli-union', 'sqli', 'high', 'input', 'regex', 'union[\s/*()]+(all[\s/*()]+)?select\b'),
    $rule('sqli-tautology', 'sqli', 'high', 'input', 'regex', '[\'"`)]\s*(or|and|\|\||&&)\s+[\'"`(]?\w{1,20}[\'"`)]?\s*(=|<|>|like)\s*[\'"`(]?\w{1,20}'),
    $rule('sqli-comment', 'sqli', 'medium', 'input', 'regex', '[\'"`]\s*\)?\s*;?\s*(--|#|/\*)'),
    $rule('sqli-sleep', 'sqli', 'high', 'input', 'regex', '\b(sleep|pg_sleep|benchmark)\s*\(\s*\d'),
    $rule('sqli-waitfor', 'sqli', 'high', 'input', 'regex', 'waitfor\s+delay\s+[\'"]'),
    $rule('sqli-stacked', 'sqli', 'high', 'input', 'regex', ';\s*(drop\s+table|delete\s+from|insert\s+into|truncate\s+table|alter\s+table|exec\s+xp_)'),
    $rule('sqli-schema', 'sqli', 'medium', 'input', 'regex', '\b(information_schema|pg_catalog|sqlite_master|mysql\.user)\b'),
    $rule('xss-script', 'xss', 'high', 'input', 'regex', '<\s*script[\s>/]'),
    $rule('xss-handler', 'xss', 'medium', 'input', 'regex', '<[a-z][^>]{0,200}\bon[a-z]{3,20}\s*='),
    $rule('xss-uri', 'xss', 'medium', 'input', 'regex', '^\s*((javascript|vbscript)\s*:|data\s*:\s*text/html)'),
    $rule('xss-tag', 'xss', 'medium', 'input', 'regex', '<\s*(iframe|object|embed|svg|math|base)[\s>/]'),
    $rule('traversal-dots', 'traversal', 'high', 'input', 'regex', '(\.\.[/\\\\]){2,}'),
    $rule('traversal-encoded', 'traversal', 'high', 'input', 'regex', '(%2e%2e|\.\.)(%2f|%5c)|%2e%2e[/\\\\]'),
    $rule('traversal-path', 'traversal', 'high', 'path', 'regex', '(\.\.|%2e%2e)(/|\\\\|%2f|%5c)'),
    $rule('lfi-system-file', 'lfi', 'high', 'input', 'regex', '/(etc/(passwd|shadow|hosts)|proc/self/(environ|cmdline)|windows/win\.ini)'),
    $rule('lfi-wrapper', 'lfi', 'high', 'input', 'regex', '\b(php|expect|phar|zip|glob|file)://'),
    $rule('lfi-system-path', 'lfi', 'high', 'path', 'regex', '/(etc/passwd|proc/self/environ|windows/win\.ini)'),
    $rule('rce-subshell', 'rce', 'high', 'input', 'regex', '(\$\(|`)\s*(cat|id|whoami|uname|wget|curl|sleep|echo|nslookup|ping)\b'),
    $rule('rce-chain', 'rce', 'high', 'input', 'regex', '(;|\||&)\s*(cat|wget|curl|bash|sh|nc|ncat|python3?|perl)\s+(/|https?:|-[a-z])'),
    $rule('rce-whoami', 'rce', 'high', 'input', 'regex', '(;|\||&)\s*(whoami|id|uname\s+-a)\s*(;|\||&|$)'),
    $rule('rce-php', 'rce', 'high', 'input', 'regex', '\b(shell_exec|passthru|proc_open|popen|base64_decode)\s*\(|\b(system|eval|assert)\([\'"$]'),
    $rule('rce-jndi', 'rce', 'high', 'input', 'regex', '\$\{\s*jndi\s*:'),
    $rule('rce-template', 'rce', 'medium', 'input', 'regex', '\{\{\s*(7\s*\*\s*7|config|self|request)\b'),
    ...$words('scanner-path', 'scanner', 'medium', 'path', [
        '/.env', '/.git/', '/.svn/', '/.aws/', '/.ssh/', '/.ds_store', '/wp-login.php', '/wp-admin', '/xmlrpc.php',
        '/wp-config', '/phpmyadmin', '/pma/', '/adminer', '/phpinfo', '/server-status', '/vendor/phpunit',
        '/cgi-bin/', '/actuator', '/boaform', '/config.json', '/backup.sql', '/dump.sql',
    ]),
    ...$words('scanner-agent', 'scanner', 'medium', 'user_agent', [
        'sqlmap', 'nikto', 'nuclei', 'masscan', 'zgrab', 'acunetix', 'nmap', 'dirbuster', 'gobuster', 'wpscan',
        'havij', 'netsparker', 'openvas', 'nessus', 'w3af', 'arachni', 'whatweb', 'feroxbuster', 'ffuf',
    ]),
    ...$words('upload', 'upload', 'high', 'upload_name', [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'sh',
        'asp', 'aspx', 'jsp', 'jspx', 'exe', 'bat', 'cmd', 'htaccess',
    ]),
];
