<?php

declare(strict_types=1);

use Dasintranet\Framework\{App, View, Loader, Request, Response, Token, Csrf};

spl_autoload_register(static function ($class) {
    $prefix = 'Dasintranet\\Framework\\';
    if (str_starts_with($class, $prefix)) { require __DIR__ . '/../src/' . substr($class, strlen($prefix)) . '.php'; }
});
$checks = 0;
function check(bool $ok, string $message): void {
    global $checks;
    if (!$ok) { throw new RuntimeException('FAILED: ' . $message); }
    $checks++;
}
function dispatch(string $method, string $uri): array {
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $uri;
    http_response_code(200);
    ob_start();
    App::run();
    return [http_response_code(), ob_get_clean()];
}
$dir = sys_get_temp_dir() . '/dasintranet-' . bin2hex(random_bytes(6));
mkdir($dir); mkdir($dir . '/layouts');
file_put_contents($dir . '/hello.php', 'Hello <?= \\Dasintranet\\Framework\\View::escape($name) ?>');
file_put_contents($dir . '/layouts/app.php', '<main><?= $content ?></main>');
file_put_contents($dir . '/buffer.php', '<?php echo "a"; ob_start(); echo "b";');
file_put_contents($dir . '/fail.php', '<?php echo "not output"; throw new \\RuntimeException("test");');
file_put_contents($dir . '/routes.php', '<?php \\Dasintranet\\Framework\\App::get("/loaded", fn() => "loaded");');
try {
    View::setPath($dir); View::share(['name'=>'shared']); View::addPath('module', $dir);
    check(View::render('hello') === 'Hello shared', 'Shared values');
    check(View::render('hello', ['name'=>'<a>']) === 'Hello &lt;a&gt;', 'Escaping');
    check(View::extend('hello') === '<main>Hello shared</main>', 'Layout');
    check(View::partial('module::hello') === 'Hello shared', 'Alias and partial');
    check(!View::exists('../hello') && !View::exists('missing'), 'Traversal rejection');
    check(View::render('buffer') === 'ab', 'Nested buffer');
    $level = ob_get_level();
    try { View::render('fail'); throw new LogicException('Expected exception'); } catch (RuntimeException) { check(ob_get_level() === $level, 'Exception cleans buffer'); }
    check(!str_contains(View::json('</script>'), '<'), 'Safe script JSON');
    Loader::boot(['routes'=>[$dir . '/routes.php']]); Loader::boot(['routes'=>[$dir . '/routes.php']]);
    check(dispatch('GET','/loaded') === [200,'loaded'], 'Flexible loader, repeated boot');
    App::get('/users/{id}', fn($id) => $id)->where('id','[0-9]+')->name('users.show');
    App::get('/users/new', fn() => 'new');
    App::get('/head', function () { echo 'echo'; return 'body'; });
    App::post('/only-post', fn() => Response::noContent());
    App::get('/array', fn() => ['ok'=>true]);
    App::middleware('deny', fn() => Response::json(['message'=>'denied'],401));
    App::group('/api', function () { App::get('/private', fn() => 'secret'); })->middleware('deny');
    App::get('/explicit', fn() => Response::json(['ok'=>true],201));
    App::get('/throws', fn() => throw new RuntimeException('secret detail'));
    App::get('/bad-json-output', fn() => [NAN]);
    class StaticController { private function __construct() {} public static function index(): string { return 'static'; } }
    class ObjectController { public function index(): string { return 'object'; } }
    App::get('/static', [StaticController::class,'index']);
    App::get('/object', [ObjectController::class,'index']);
    check(dispatch('GET','/users/new') === [200,'new'], 'Static route priority');
    check(dispatch('GET','/users/23') === [200,'23'] && App::url('users.show',['id'=>23]) === '/users/23', 'Parameter and route name');
    check(dispatch('GET','/users/abc')[0] === 404, 'Constraint');
    check(dispatch('GET','/only-post')[0] === 405 && dispatch('OPTIONS','/only-post') === [204,''], '405 and OPTIONS');
    check(dispatch('HEAD','/head') === [200,''], 'HEAD suppresses echo and return');
    check(dispatch('GET','/array') === [200,'{"ok":true}'], 'Automatic JSON');
    check(dispatch('GET','/explicit') === [201,'{"ok":true}'], 'Explicit response');
    check(dispatch('GET','/api/private') === [401,'{"message":"denied"}'], 'Middleware short circuit');
    check(dispatch('GET','/static') === [200,'static'] && dispatch('GET','/object') === [200,'object'], 'Controller types');
    check(dispatch('GET','/throws') === [500,'500 Internal Server Error'], 'Safe error');
    check(dispatch('GET','/bad-json-output')[0] === 500, 'Response encoding error is server error');
    App::setBasePath('/base');
    check(dispatch('GET','/base/users/23') === [200,'23'] && dispatch('GET','/users/23')[0] === 404, 'Base path');
    check(App::url('users.show',['id'=>23]) === '/base/users/23', 'Base path generation');
    App::setBasePath('');
    App::cors(['origins'=>['https://frontend.example']]);
    $_SERVER['HTTP_ORIGIN']='https://frontend.example'; $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD']='POST';
    check(dispatch('OPTIONS','/only-post') === [204,''], 'CORS preflight');
    $_SERVER['HTTP_ORIGIN']='https://denied.example';
    check(dispatch('OPTIONS','/only-post')[0] === 403, 'Denied preflight');
    unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD']);
    $_SERVER['HTTP_AUTHORIZATION']='Bearer abc-123';
    check(Request::bearerToken() === 'abc-123', 'Bearer');
    $_GET=['x'=>'a']; $_POST=['y'=>'b'];
    check(Request::get('x') === 'a' && Request::post('y') === 'b', 'Request data');
    $token = Token::generate();
    check(strlen($token) === 64 && Token::verify($token, Token::hash($token)) && !Token::verify('wrong',Token::hash($token)), 'Opaque tokens');
    session_save_path(sys_get_temp_dir()); session_start();
    $csrf = Csrf::token();
    check(Csrf::validate($csrf) && !Csrf::validate('wrong'), 'CSRF');
    check(Csrf::rotate() !== $csrf && !Csrf::validate($csrf), 'Rotate CSRF');
    session_destroy();
    try { Response::redirect("/x\r\nX-Bad: yes"); throw new LogicException('Expected exception'); } catch (InvalidArgumentException) { $checks++; }
    check(Response::download($dir . '/hello.php', 'test.txt')->headers['Content-Disposition'] !== '', 'Download headers');
} finally {
    foreach (glob($dir . '/layouts/*') as $f) { unlink($f); }
    rmdir($dir . '/layouts'); foreach (glob($dir . '/*') as $f) { unlink($f); } rmdir($dir);
}
echo "$checks core checks passed\n";
