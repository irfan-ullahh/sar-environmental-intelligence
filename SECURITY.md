# Security Policy

## Supported Versions

| Version | Supported |
| --- | --- |
| `main` (latest) | ✅ |
| Older commits | ❌ |

Elite Vision tracks a single rolling `main` branch; only the latest commit receives security fixes.

## Reporting a Vulnerability

Please **do not open a public issue** for security vulnerabilities.

Instead, report privately using GitHub's [private vulnerability reporting](https://github.com/irfan-ullahh/sar-environmental-intelligence/security/advisories/new) (Security → Advisories → Report a vulnerability).

Please include:

- A description of the issue and its impact
- Steps to reproduce or a proof of concept
- Affected version/commit and environment details

You can expect an acknowledgement within **72 hours** and a remediation timeline after triage. Please allow reasonable time for a fix before any public disclosure.

## Scope

This project ingests public NASA data and stores demo telemetry. Relevant areas include:

- Server-side request handling and input validation
- Reflected/stored XSS in Blade and Alpine payloads
- Cache poisoning or insecure deserialization
- Exposure of secrets such as `VITE_MAPBOX_TOKEN` or database credentials

## Safe Harbor

Good-faith security research performed against your own local deployment is welcome and will not be pursued. Do not test against infrastructure you do not own or have permission to test.
