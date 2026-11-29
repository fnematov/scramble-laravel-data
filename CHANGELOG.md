# Changelog

All notable changes to `scramble` will be documented in this file.

## Unreleased

- `#[ResponseStatus]` on a Data class or controller method and `scramble.laravel_data.status_resolver` set the status of a Data response (e.g. 202).
- `servers_relative` writes a server without a scheme and host as a relative path (`/api/v1`).
