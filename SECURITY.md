# Security policy

## Supported versions

AgriScope is an actively developed portfolio project. Security fixes are applied to the latest version on the `main` branch.

## Reporting a vulnerability

Please use the repository's **Security** tab and select **Report a vulnerability** to contact the maintainer privately. If private vulnerability reporting is unavailable, contact the repository owner privately to arrange a secure way to share the report.

Include enough information to reproduce and investigate the issue:

- The affected feature, route, or component.
- The account role and relevant authorization context.
- Steps to reproduce the issue and the expected and observed behavior.
- The application version or commit hash, when available.

Please redact credentials, access tokens, personal information, and operational data from reproduction material. Avoid public issues or pull requests that disclose exploitable vulnerabilities before the maintainer has reviewed them.

## Public demo

The hosted demonstration is intended for exploring AgriScope with fictional operational data. Security research should be conducted against a local installation using test accounts, rather than accessing other visitors' data or disrupting the hosted service.

## Project security priorities

AgriScope prioritizes tenant isolation, customer-specific authorization, secure account management, and validated Excel imports. Reports involving unauthorized access to tenant or customer records, credential exposure, privilege escalation, or unsafe workbook handling are particularly valuable.
