<?php

declare(strict_types=1);

namespace App\GameModels\Tests;

use App\GameModels\StaticCache;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use Throwable;

/**
 * What a request leaves in a static property of the models must be gone after {@see StaticCache::clear()}.
 *
 * Every static property of every class of the models is made dirty, then cleared. A property that is not back at its
 * declared value is not reset by the `clearStaticCache()` of its class, or that class is not called by
 * {@see StaticCache::clear()}.
 */
final class StaticCacheTest extends TestCase
{
    /** @var array<string, mixed> Declared values by `Class::$property`, restored after the test */
    private array $initial = [];

    /** @var array<string, ReflectionProperty> */
    private array $properties = [];

    protected function tearDown(): void {
        foreach ($this->properties as $key => $property) {
            $property->setValue(null, $this->initial[$key]);
        }
    }

    #[Test]
    public function every_static_property_is_back_at_its_declared_value_after_the_clear(): void {
        $this->properties = $this->staticProperties();
        self::assertNotEmpty($this->properties, 'No static property was found: the scan of the models is broken.');

        foreach ($this->properties as $key => $property) {
            // An uninitialized typed property cannot be returned to that state: it needs a declared value to clear to.
            self::assertTrue(
                $property->hasDefaultValue(),
                $key . ' has no declared value: declare one (`?array $x = null`), static properties cannot be unset.',
            );
            $this->initial[$key] = $property->getDefaultValue();
            $property->setValue(null, $this->dirtyValue($key, $property));
        }

        StaticCache::clear();

        $left = [];
        foreach ($this->properties as $key => $property) {
            if ($property->getValue() !== $this->initial[$key]) {
                $left[] = $key;
            }
        }
        self::assertSame(
            [],
            $left,
            'Static state survives StaticCache::clear(): reset it in clearStaticCache() of its class and call that from StaticCache::clear().',
        );
    }

    /**
     * @return array<string, ReflectionProperty> Non-constant static properties of the models by `Class::$property`
     */
    private function staticProperties(): array {
        $root = dirname(__DIR__);
        $properties = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = $file->getPathname();
            if ($file->getExtension() !== 'php' || str_starts_with($path, $root . '/tests/')) {
                continue;
            }
            $class = 'App\\GameModels\\' . str_replace('/', '\\', substr($path, strlen($root) + 1, -4));
            try {
                if ( ! class_exists($class)) { // traits, interfaces and enums have no state of their own
                    continue;
                }
                $reflection = new ReflectionClass($class);
            } catch (Throwable $e) {
                self::fail($class . ' cannot be loaded, so its static properties are not covered: ' . $e->getMessage());
            }
            // A static property of a trait is declared by every class that uses it: the using classes are covered here.
            foreach ($reflection->getProperties(ReflectionProperty::IS_STATIC) as $property) {
                if ($property->getDeclaringClass()->getName() === $class) {
                    $properties[$class . '::$' . $property->getName()] = $property;
                }
            }
        }
        ksort($properties);
        return $properties;
    }

    private function dirtyValue(string $key, ReflectionProperty $property): mixed {
        $type = $property->getType();
        $name = $type instanceof ReflectionNamedType ? $type->getName() : null;
        $initial = $this->initial[$key];
        return match ($name) {
            'array' => ['left over from a request' => 1],
            'bool' => $initial !== true,
            'string' => 'left over from a request',
            'int' => 1,
            'float' => 1.5,
            default => self::fail($key . ' has a type the test cannot make dirty: extend StaticCacheTest::dirtyValue().'),
        };
    }
}
