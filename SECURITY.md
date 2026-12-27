# Security Policy

## Supported Versions

Security fixes are released for the latest minor version only.

| Version | Supported |
| ------- | --------- |
| 7.3.x   | Yes       |
| < 7.3   | No        |

If you are using an older version, upgrade to the latest release to receive security fixes.

## Reporting a Vulnerability

**Do not report security vulnerabilities through public GitHub issues, pull requests, discussions or Slack.**

Report them privately through GitHub instead:

1. Open the [private vulnerability report form](https://github.com/Kunstmaan/KunstmaanBundlesCMS/security/advisories/new). You can also reach it from the repository's **Security** tab with **Report a vulnerability**.
2. Describe the vulnerability and submit the report.

You need a GitHub account to submit a report. Only you and the maintainers can see it. We do not accept security reports by email.

Please submit a separate report for each vulnerability, and include:

- the affected bundle(s) and version(s)
- the type of vulnerability and its impact
- the access an attacker needs, such as anonymous, authenticated admin user or a specific role
- the steps to reproduce it, ideally with a minimal proof of concept
- any relevant configuration, and the PHP and Symfony versions used
- a suggested fix or workaround, if you have one

## What to Expect

We handle reports on a best-effort basis, and all communication takes place in the private report:

1. We review the report and may ask for more information.
2. If we confirm the vulnerability, we prepare a fix in private. You are welcome to contribute to it or review it.
3. We release the fix and publish a [security advisory](https://github.com/Kunstmaan/KunstmaanBundlesCMS/security/advisories), requesting a CVE where appropriate.
4. We credit you in the advisory, unless you prefer to remain anonymous.

If we do not consider the report a vulnerability, we explain why and may ask you to open a regular issue.

Please keep the details private until the advisory is published.

## Scope

This policy covers the code in this repository and the `kunstmaan/*` bundles released from it.

Report vulnerabilities in third-party dependencies to the project concerned. For Symfony, follow the [Symfony security process](https://symfony.com/security). If the vulnerability is caused by how Kunstmaan CMS uses a dependency, report it to us.

Only test against installations that you own or have permission to test.
