<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesEvaluator;

use Fnematov\ScrambleLaravelData\Exceptions\RulesEvaluationException;
use Fnematov\ScrambleLaravelData\Infer\Reflector\ClassReflector;
use Illuminate\Http\Request;
use Throwable;

class FormRequestRulesEvaluator implements RulesEvaluator
{
    public function __construct(
        private ClassReflector $classReflector,
        private string $method,
    ) {}

    public function handle(): array
    {
        try {
            return $this->rules($this->classReflector->className, $this->method);
        } catch (Throwable $e) {
            throw RulesEvaluationException::fromExceptions([self::class => $e]);
        }
    }

    protected function rules(string $requestClassName, string $method)
    {
        /** @var Request $request */
        $request = (new $requestClassName);

        $rules = [];

        if (method_exists($request, 'setMethod')) {
            $request->setMethod(strtoupper($method));
        }

        if (method_exists($request, 'rules')) {
            $rules = $request->rules();
        }

        return $rules;
    }
}
