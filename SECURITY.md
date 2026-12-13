# Security policy

## Supported versions

Security fixes are made for the latest minor release of the current major
version of `jonasarts/swiss-qr-bill` and shipped as a new patch release.

| Version           | Supported                              |
|-------------------|----------------------------------------|
| 2.x, latest minor | yes                                    |
| 2.x, older minor  | no (update to the latest 2.x minor)    |
| < 2.0             | no                                     |

## Reporting a vulnerability

Please do **not** report a security vulnerability in a public GitHub issue,
pull request or discussion.

Send the report by e-mail to **symfony@jonasarts.com**, with:

- the affected version(s) of `jonasarts/swiss-qr-bill` (and of PHP, if relevant),
- a description of the vulnerability and its impact,
- the steps or a minimal example to reproduce it.

You get an answer once the report has been reviewed. A confirmed vulnerability
is fixed in a new patch release and documented in the
[change log](CHANGELOG.md); please keep it confidential until that release is
published. The library has no runtime dependencies besides PHP and its `ctype` and
`mbstring` extensions; a vulnerability in PHP itself belongs to the PHP project:
report it there.
