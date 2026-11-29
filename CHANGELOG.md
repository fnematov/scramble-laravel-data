# Changelog

All notable changes to `scramble` will be documented in this file.

## Unreleased

- Responses that share a status keep their `x-*` extensions when merged: lists join without repeats (`x-error-codes`), maps keep every key, a scalar keeps the first value.

- `#[ResponseStatus]` on a Data class or controller method and `scramble.laravel_data.status_resolver` set the status of a Data response (e.g. 202).
- `servers_relative` writes a server without a scheme and host as a relative path (`/api/v1`).
- `ThrottleRequestsDescriber` (registered by default) documents a 429 with a required `Retry-After` on every throttled route, group throttles included; middleware describers now see the HTTP kernel's aliases and groups.
- `scramble:diff <base> <current> [--agreed=] [--agreed-base=]` lists the breaking changes between two exports (removed paths fail, changed type/format warn, agreed removals waive); `scramble.diff.append_only_paths`.
- `#[RequestBody(Class, contentType:)]` (repeatable) and `#[QueryParametersFrom(DataClass)]` document input an action reads from the request instead of taking as an argument.
- Relations: a declared source whose field is not in the request, or whose path is not in the source response, is a warning (an error under `relations.strict`); each relations warning is now reported, not only the first.
