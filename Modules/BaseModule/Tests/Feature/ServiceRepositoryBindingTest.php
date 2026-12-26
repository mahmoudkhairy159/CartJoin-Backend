<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Illuminate\Support\Facades\File;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use ReflectionClass;
use ReflectionNamedType;
use Tests\TestCase;

final class ServiceRepositoryBindingTest extends TestCase
{
    public function test_services_depend_on_resolvable_repository_contracts(): void
    {
        $concrete = [];
        $resolved = [];
        foreach (File::directories(base_path('Modules')) as $modulePath) {
            $directory = $modulePath.'/App/Services';
            if (! is_dir($directory)) {
                continue;
            }
            $module = basename($modulePath);
            foreach (File::allFiles($directory) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $class = 'Modules\\'.$module.'\\App\\Services\\'.str_replace(DIRECTORY_SEPARATOR, '\\', substr($file->getRelativePathname(), 0, -4));
                if (! class_exists($class)) {
                    continue;
                }
                $reflection = new ReflectionClass($class);
                foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
                    $type = $parameter->getType();
                    if (! $type instanceof ReflectionNamedType || ! str_starts_with($type->getName(), 'Modules\\')) {
                        continue;
                    }
                    $dependency = $type->getName();
                    if (str_contains($dependency, '\\Repositories\\') && ! interface_exists($dependency)) {
                        $concrete[] = $class.'::$'.$parameter->name.' uses '.$dependency;
                    }
                    if ($dependency === CrudRepositoryInterface::class) {
                        $service = $this->app->make($class);
                        self::assertInstanceOf($dependency, $reflection->getProperty($parameter->name)->getValue($service));

                        continue;
                    }
                    if (str_ends_with($dependency, 'RepositoryInterface') && ! isset($resolved[$dependency])) {
                        $resolved[$dependency] = $this->app->make($dependency);
                        self::assertInstanceOf($dependency, $resolved[$dependency]);
                    }
                }
            }
        }
        self::assertSame([], $concrete);
        self::assertNotEmpty($resolved);
    }

    public function test_generic_crud_contracts_are_not_registered_to_abstract_implementations(): void
    {
        self::assertFalse($this->app->bound(BaseServiceInterface::class));
        self::assertFalse($this->app->bound(CrudRepositoryInterface::class));
    }

    public function test_controller_actions_depend_on_service_contracts(): void
    {
        $concrete = [];
        $checked = [];
        foreach (app('router')->getRoutes() as $route) {
            $class = $route->getControllerClass();
            if (! $class || ! str_starts_with($class, 'Modules\\')) {
                continue;
            }
            $controller = new ReflectionClass($class);
            $action = str_contains($route->getActionName(), '@') ? $route->getActionMethod() : '__invoke';
            foreach ([$controller->getConstructor(), $controller->getMethod($action)] as $method) {
                if ($method === null || isset($checked[$class][$method->name])) {
                    continue;
                }
                $checked[$class][$method->name] = true;
                foreach ($method->getParameters() as $parameter) {
                    $type = $parameter->getType();
                    if ($type instanceof ReflectionNamedType && str_starts_with($type->getName(), 'Modules\\')
                        && str_contains($type->getName(), '\\Services\\') && ! interface_exists($type->getName())) {
                        $concrete[] = $class.'::'.$method->name.' depends on '.$type->getName();
                    }
                }
            }
        }
        self::assertNotEmpty($checked);
        self::assertSame([], $concrete);
    }
}
