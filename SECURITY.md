# Security Policy

## Supported versions
The latest release on `main` (currently 1.0.x).

## Reporting a vulnerability
Please **do not open a public issue**. Use GitHub's private advisory form: *Security* tab → *Report a vulnerability*. Include steps to reproduce, the affected version and the impact.

## Scope
Session handling, input validation, XSS / CSRF, request limits, and anything that lets a client see hidden cards or alter game state illegally. The built-in protections are listed in [docs/DEPLOY.md](docs/DEPLOY.md).

## Not in scope
Using the code for real-money gambling is outside what the author supports (see LICENSE); issues arising from such modifications are not accepted.
