<?php

namespace Tests\Feature;

use Closure;
use ReflectionFunction;
use ReflectionMethod;
use Tests\TestCase;

final class RouteCaseInventoryTest extends TestCase
{
    /** A route name alone is not unique. Check the actual domain, verb and URI first. */
    public function test_every_registered_verb_has_a_case_for_the_current_public_action(): void
    {
        $known = [];
        foreach ($this->rows('docs/qa/airmius-web-pruefmatrix.csv') as [$id]) {
            $known[$id] = true;
        }
        preg_match_all('/^\| (R30-\d{2}) \| [^|\n]+ \| [^|\n]+ \| [^|\n]+ \|$/m',
            str_replace("\r", '', file_get_contents(base_path('docs/qa/route-coverage-followup.md'))), $additional);
        $this->assertNotEmpty($additional[1]);
        $this->assertSame($additional[1], array_values(array_unique($additional[1])));
        $known += array_fill_keys($additional[1], true);

        $assigned = $used = [];
        foreach ($this->rows('tests/Fixtures/route_cases.csv') as $row) {
            $this->assertCount(6, $row);
            [$verb, $domain, $uri, $name, $action, $ids] = $row;
            $key = "$verb $domain/$uri";
            $this->assertArrayNotHasKey($key, $assigned);
            $assigned[$key] = [$name, $action];
            foreach (explode(',', $ids) as $id) {
                $this->assertArrayHasKey($id, $known, "$key references an unknown case");
                $used[$id] = true;
            }
        }
        $this->assertSame([], array_values(array_diff($additional[1], array_keys($used))));

        $unassigned = [];
        foreach (app('router')->getRoutes() as $route) {
            $handler = $route->getAction('uses');
            if ($handler instanceof Closure) {
                $source = (new ReflectionFunction($handler))->getFileName();
                $this->assertNotFalse($source);
                $action = 'Closure@'.str_replace('\\', '/', substr($source, strlen(base_path()) + 1));
            } else {
                $name = ltrim($route->getActionName(), '\\');
                [$controller, $method] = str_contains($name, '@') ? explode('@', $name, 2) : [$name, '__invoke'];
                $action = $controller.'@'.$method;
                $this->assertTrue((new ReflectionMethod($controller, $method))->isPublic(), $action);
            }
            foreach ($route->methods() as $verb) {
                $key = $verb.' '.$route->getDomain().'/'.$route->uri();
                if (! isset($assigned[$key])) {
                    $unassigned[] = $key.' '.$action;
                    continue;
                }
                $this->assertSame([(string) $route->getName(), $action], $assigned[$key], $key);
                unset($assigned[$key]);
            }
        }
        $this->assertSame([], $unassigned, 'New or duplicate registrations need an explicit decision');
        $this->assertSame([], array_keys($assigned), 'Stale or changed route registrations');
    }

    private function rows(string $path): \Generator
    {
        $file = fopen(base_path($path), 'rb');
        try {
            fgetcsv($file, null, ';', '"', '');
            while (($row = fgetcsv($file, null, ';', '"', '')) !== false) {
                yield $row;
            }
        } finally {
            fclose($file);
        }
    }
}
