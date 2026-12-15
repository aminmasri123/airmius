<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use PHPUnit\Event\Facade as Events;
use PHPUnit\Event\Test\Passed;
use PHPUnit\Event\Test\PassedSubscriber;
use PHPUnit\Event\Test\Prepared;
use PHPUnit\Event\Test\PreparedSubscriber;

$root = getcwd();
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite'
    || getenv('DB_DATABASE') !== ':memory:' || getenv('DB_URL') || getenv('MAIL_MAILER') !== 'array'
    || ! preg_match('/\A[a-z0-9-]{4,45}\z/', (string) getenv('TEST_TOKEN'))
    || ! is_file($root.'/artisan') || is_file($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Run from the project root using isolated SQLite tests and a unique TEST_TOKEN.');
}
require_once $root.'/vendor/autoload.php';

final class RouteObservationBuffer
{
    public array $requests = [];

    /** Only record the name of a checked-in page, never its props, URL or a dynamic identifier. */
    public function component(object $response): ?string
    {
        if (! method_exists($response, 'getOriginalContent')) {
            return null;
        }
        $original = $response->getOriginalContent();
        if ($original instanceof Illuminate\View\View) {
            $page = $original->getData()['page'] ?? null;
        } elseif ($response->headers->get('X-Inertia') === 'true' && is_array($original)) {
            $page = $original;
        } else {
            return null;
        }
        $name = is_array($page) ? ($page['component'] ?? null) : null;

        return is_string($name) && preg_match('~\A[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\z~', $name)
            && is_file(__DIR__.'/../resources/js/Pages/'.$name.'.vue') ? $name : null;
    }
}

$buffer = new RouteObservationBuffer;
if (! is_dir($root.'/tmp') && ! mkdir($root.'/tmp', 0700, true) && ! is_dir($root.'/tmp')) {
    throw new RuntimeException('Cannot initialize the temporary observation directory.');
}
$file = $root.'/tmp/routes-observed-'.getenv('TEST_TOKEN').'.jsonl';
$stream = fopen($file, 'xb');
if ($stream === false) {
    throw new RuntimeException('A new TEST_TOKEN is required for every observation.');
}
Events::instance()->registerSubscribers(
    new class($buffer) implements PreparedSubscriber
    {
        public function __construct(private RouteObservationBuffer $buffer) {}

        public function notify(Prepared $event): void
        {
            $this->buffer->requests = [];
            $app = Facade::getFacadeApplication();
            if (! $app || ! $app->bound('events')) {
                return;
            }
            // Some isolated tests create a second named connection for commit callbacks.
            $connection = config('database.connections.'.config('database.default'));
            if (! $app->environment('testing') || ($connection['driver'] ?? null) !== 'sqlite'
                || ($connection['database'] ?? null) !== ':memory:' || ! empty($connection['url'])
                || config('mail.default') !== 'array') {
                throw new RuntimeException('Unexpected test environment.');
            }
            Http::preventStrayRequests();
            $app['events']->listen(RequestHandled::class, function (RequestHandled $handled): void {
                $route = $handled->request->route();
                if ($route instanceof Illuminate\Routing\Route) {
                    $this->buffer->requests[] = [
                        $handled->request->method(), $route->getDomain(), $route->uri(),
                        $route->getName(), $route->getActionName(), $handled->response->getStatusCode(),
                        $this->buffer->component($handled->response),
                    ];
                }
            });
        }
    },
    new class($buffer, $stream) implements PassedSubscriber
    {
        public function __construct(private RouteObservationBuffer $buffer, private $stream) {}

        public function notify(Passed $event): void
        {
            $test = $event->test();
            if ($test instanceof PHPUnit\Event\Code\TestMethod && $this->buffer->requests) {
                fwrite($this->stream, json_encode([
                    'test' => $test->className().'::'.$test->methodName(),
                    'requests' => $this->buffer->requests,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL);
            }
        }
    }
);
