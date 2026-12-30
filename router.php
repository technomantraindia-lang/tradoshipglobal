<?php
// Only for testing on your own computer: php -S localhost:8010 router.php
$path = strtolower(rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)));
if (preg_match('#(^|/)(data|\.[^/]*)(/|$)#', str_replace('\\', '/', $path))) {
    http_response_code(403);
    exit('Forbidden');
}
return false;
