<?php

namespace Fnematov\ScrambleLaravelData\Tests;

use Closure;
use Fnematov\ScrambleLaravelData\Infer\Context;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\ScrambleServiceProvider;
use Fnematov\ScrambleLaravelData\Support\Helpers\JsonResourceHelper;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\RulesToParameters;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Routing\Route;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelData\LaravelDataServiceProvider;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Scramble::throwOnError();

        $this->app->when(RulesToParameters::class)
            ->needs('$validationNodesResults')
            ->give([]);

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Fnematov\\ScrambleLaravelData\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    protected function getScrambleRoutes()
    {
        $routes = \Illuminate\Support\Facades\Route::getRoutes()->getRoutes();

        return array_values(array_filter(
            $routes,
            fn ($r) => ! $r->named('storage.*'),
        ));
    }

    protected function tearDown(): void
    {
        Context::reset();

        JsonResourceHelper::$jsonResourcesModelTypesCache = [];

        Scramble::$tagResolver = null;
        Scramble::$enforceSchemaRules = [];
        Scramble::$defaultRoutesIgnored = false;
        Scramble::$extensions = [];

        parent::tearDown();
    }

    protected function getPackageProviders($app)
    {
        return [
            LaravelDataServiceProvider::class,
            ScrambleServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');
        config()->set('scout.driver', 'collection');
        config()->set('permission.table_names.roles', 'roles');
        // Exact-schema assertions elsewhere; tests/Examples turns providers on.
        config()->set('scramble.examples.providers', []);
    }

    protected function defineDatabaseMigrations()
    {
        $this->loadMigrationsFrom(__DIR__.'/migrations');
    }

    public function generateForRoute(Closure $param)
    {
        $route = $param();

        Scramble::routes(fn (Route $r) => $r->uri === $route->uri);

        return app()->make(\Fnematov\ScrambleLaravelData\Generator::class)();
    }
}
