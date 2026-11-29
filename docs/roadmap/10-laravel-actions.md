# 10 — Laravel Actions as controllers

Status: not scheduled · Size: M · Package: `lorisleiva/laravel-actions` ^2 (optional)

## Problem

With `lorisleiva/laravel-actions` a class using `AsAction` (or `AsController`) is registered as a
route action: `Route::post('/users', CreateUser::class)`. At request time the package's
`ControllerDecorator` rewrites the route's `uses` from `CreateUser@__invoke` to
`CreateUser@asController` (or `@handle`), validates the request with the action's own `rules()`
and `authorize()`, runs the method, and passes the result through `jsonResponse()` when the
action defines it (`lorisleiva/laravel-actions: src/Decorators/ControllerDecorator.php`,
`replaceRouteMethod()`, `getDefaultRouteMethod()`, `shouldValidateRequest()`, `__invoke()`).

Scramble PRO documents such routes from the right method, documents the action's `rules()` as the
request body, adds `403` when `authorize()` exists, and reuses `handle()`'s PHPDoc when
`asController()` has none.

This package sees the route before any request, so the rewrite has not happened:

- `RouteInfo::className()`/`methodName()` read `uses` verbatim (`src/Support/RouteInfo.php:58–70`),
  so the analysed method is the trait's `__invoke(mixed ...$arguments): mixed` from
  `Lorisleiva\Actions\Concerns\AsController` — no parameters, `mixed` response, no PHPDoc.
- Request parameters come from a request-typed action parameter that has a `rules()` method
  (`src/Support/OperationExtensions/ParameterExtractor/FormRequestParametersExtractor.php:91–100`);
  `ActionRequest` has none (the rules live on the action), and validation does not even require
  an `ActionRequest` parameter.
- `422`/`403` are attached only for a `FormRequest` argument with `rules`/`authorize`
  (`src/Support/OperationExtensions/ErrorResponsesExtension.php:118–157`).

## Proposed behaviour

Input:

```php
class UpdateUser
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
        ];
    }

    /**
     * Update a user.
     *
     * Changes the name and email of one user.
     */
    public function handle(User $user, array $data): User
    {
        $user->update($data);

        return $user;
    }

    public function asController(User $user, ActionRequest $request): User
    {
        return $this->handle($user, $request->validated());
    }

    public function jsonResponse(User $user): UserResource
    {
        return new UserResource($user);
    }
}

Route::put('/users/{user}', UpdateUser::class);
```

Expected operation:

```yaml
put /users/{user}:
  summary: Update a user.                   # from handle(): asController has no PHPDoc
  description: Changes the name and email of one user.
  parameters:
    - { name: user, in: path, required: true, schema: { type: integer } }
  requestBody:
    content:
      application/json:
        schema:
          type: object
          properties:
            name: { type: string, maxLength: 255 }
            email: { type: string, format: email }
          required: [name, email]
  responses:
    '200': UserResource                      # jsonResponse() return type, not asController's
    '403': AuthorizationException
    '404': ModelNotFoundException
    '422': ValidationException
```

Rules mirroring the decorator:

| Situation | Analysed method | Validation documented |
|---|---|---|
| `uses` ends in `@__invoke`, `asController()` exists | `asController` | yes, if a validation method exists |
| `uses` ends in `@__invoke`, no `asController()` | `handle` | same |
| explicit method (`[UpdateUser::class, 'custom']`) | `custom` | no (the decorator skips it) |
| action uses `WithAttributes` | as above | no |

"A validation method exists" = `authorize`, `rules`, `withValidator`, `afterValidator` or
`getValidator`, exactly the decorator's `hasAnyValidationMethod()`.

## Design

1. **Route method resolution hook.** Add a small, upstream-shaped hook to `RouteInfo`:
   a list of `RouteActionResolver` callables consulted by `className()`/`methodName()`/
   `reflectionMethod()`/`getActionReflector()`, each taking the class and method and returning a
   replacement method name or `null`. Ship `Support\LaravelActions\ActionRouteResolver` that,
   when the class uses `Lorisleiva\Actions\Concerns\AsController` (`class_uses_recursive`) and the
   method is `__invoke`, returns `asController` or `handle` — the decorator's
   `getDefaultRouteMethod()` rule. Registered only when the trait exists.
2. **PHPDoc fallback.** `RouteInfo::phpDoc()` (`:72–83`): when the resolved method has no
   docblock and the class is an action, use `handle()`'s parsed PHPDoc.
3. **Request parameters.** `ParameterExtractor\LaravelActionRulesParametersExtractor` (registered
   before `FormRequestParametersExtractor` in `src/Configuration/ParametersExtractors.php`):
   if the action has a validation method and validation applies (table above), evaluate the
   action class's `rules()` with `ComposedFormRequestRulesEvaluator` and a `ClassReflector` of the
   action class (`FormRequestParametersExtractor.php:113–139` does the same for a request class),
   body vs query by HTTP method as there. Also call `FormRequestParametersExtractor::ignoreInstanceOf(ActionRequest::class)`.
4. **Error responses.** Extend `ErrorResponsesExtension::attachCustomRequestExceptions()` with an
   action branch: validation applies and `rules`/`withValidator`/`afterValidator`/`getValidator`
   exists → `ValidationException`; `authorize()` exists and does not literally return `true` →
   `AuthorizationException` (same literal check as `:143–155`).
5. **Response.** When `jsonResponse()` exists, the documented response type is the return type of
   `jsonResponse()` called with the analysed method's return type as its first argument (infer it
   through the method's `FunctionType`, with the template bound to the run method's result).
   `htmlResponse()` is ignored (an API document assumes `Accept: application/json`).
6. **Optional summary from the class name.** Config `scramble.laravel_actions.summary_from_class_name`
   (bool, default `false`): when true and no PHPDoc summary exists, `CreateUser` → "Create user",
   the PRO documentation's recipe made built-in.

## Edge cases

- `getControllerMiddleware()` adds middleware at runtime; read it only when the method has no
  parameters and returns a literal array (then auth/throttle/`can:` middleware feed the existing
  `401`/`429`/`403` detection), otherwise ignore it.
- Route parameters are resolved positionally into `asController(...)` by the decorator — the
  existing path-parameter extractor already maps signature parameters by name; positional
  binding of untyped parameters is documented as today.
- An action used as a route and as a job/listener — only the route matters here.
- `rules()` with dependencies (`rules(ActionRequest $request)`) — the rules evaluator already
  handles a request argument for form requests; reuse its fallback and diagnostics.
- `prepareForValidation()` changing input — not documented (same as for form requests).

## Test plan

Stubs in `tests/Support/LaravelActions/stubs.php`: `Lorisleiva\Actions\Concerns\AsAction`,
`AsController` (with the real `__invoke(mixed ...$arguments)`), `WithAttributes`,
`Lorisleiva\Actions\ActionRequest extends FormRequest`. New `tests/Support/LaravelActionsTest.php`:

1. `__invoke` route with `asController()` → parameters and response from `asController`.
2. Without `asController()` → `handle()` analysed.
3. Explicit route method → that method, no request body from `rules()`, no `422`.
4. `rules()` → request body schema and `422`; a GET route → query parameters.
5. `authorize()` returning a non-literal → `403`; returning literal `true` → no `403`.
6. `WithAttributes` trait → no validation documented.
7. PHPDoc only on `handle()` → summary/description from it.
8. `jsonResponse()` → response is its return type.
9. `summary_from_class_name` on → "Create user"; off → no summary.
10. A non-action invokable controller → unchanged (resolver returns `null`).

## Size

M — a resolver hook in `RouteInfo`, one parameter extractor, an error-response branch, response
override, ~10 tests and stubs.

## Risks

- The `RouteInfo` hook touches upstream core; keep it minimal and generic so it can be proposed
  upstream instead of living as a fork-only patch.
- Behaviour copied from `ControllerDecorator` can drift with new package versions; pin the rule
  set to `^2` and reference the decorator methods in the resolver's docblock.

## Dependencies

None.
