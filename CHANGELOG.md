# Changelog

All notable changes to `scramble` will be documented in this file.

## Unreleased

- `ThrottleRequestsDescriber` adds no 429 to a route whose action carries `#[IgnoreResponse(429)]` or whose name or URI matches `scramble.throttle.except`, for a throttled route that does not answer with the documented error envelope.
- The static analysis caches (reflectors with their parsed AST, name contexts, resource models, the schema-enforcement references) are flushed when a generation starts and when it ends (`Infer\AnalysisCaches::flush()`), so a long-lived worker or test suite keeps no analysis between exports and a second export re-checks every schema.
- Every generation analyses the code from scratch (a fresh `Infer` and `Index`, a fresh inference context): a second export in the same container no longer loses the body and query parameters inferred from `$request->…` calls.
- `#[RequestBody]` and `#[QueryParametersFrom]` also go on a Data class: an action taking it documents the declared input instead of the class's own schema; `DeclaredRequestDataExtension::documentDeclaredOn()` applies a class's declaration to an operation an extension builds.
- `scramble:diff` reads a `$ref` to `components.responses` as that component's body in both documents (a referenced response turned inline at a shared status is not a removal, a dropped `x-error-codes` entry is), and takes `diff.prose_extensions` (`x-*` keys read as prose) and `diff.ticket_pattern`.
- Responses that share a status keep their `x-*` extensions when merged: lists join without repeats (`x-error-codes`), maps keep every key, a scalar keeps the first value.

- `#[ResponseStatus]` on a Data class or controller method and `scramble.laravel_data.status_resolver` set the status of a Data response (e.g. 202).
- `servers_relative` writes a server without a scheme and host as a relative path (`/api/v1`).
- `ThrottleRequestsDescriber` (registered by default) documents a 429 with a required `Retry-After` on every throttled route, group throttles included; middleware describers now see the HTTP kernel's aliases and groups.
- `scramble:diff <base> <current> [--agreed=] [--agreed-base=]` lists the breaking changes between two exports (removed paths fail, changed type/format warn, agreed removals waive); `scramble.diff.append_only_paths`.
- `#[RequestBody(Class, contentType:)]` (repeatable) and `#[QueryParametersFrom(DataClass)]` document input an action reads from the request instead of taking as an argument.
- Relations: a declared source whose field is not in the request, or whose path is not in the source response, is a warning (an error under `relations.strict`); each relations warning is now reported, not only the first.
