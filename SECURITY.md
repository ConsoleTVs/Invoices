# Security Policy

## Supported versions

Only the latest 2.x release receives security fixes. 1.9.0 and later require
`dompdf/dompdf` ^3.1.6, because every older dompdf release has known
vulnerabilities (chroot bypass, SVG local file read, denial of service).
Applications that cannot move to PHP 8.4 and Laravel 12 should at least run 1.9.x.

## Reporting a vulnerability

Please do not open a public issue. Report it privately with GitHub's private
vulnerability reporting:

<https://github.com/ConsoleTVs/Invoices/security/advisories/new>

Include the affected version, a description of the impact and, if possible, a
minimal reproduction. You will get a reply as soon as the maintainer can look at
it, and a fix is released together with a published advisory.

## Hardening notes

Invoices renders HTML with dompdf. Treat the item names, notes, customer
details, logo and image URLs as untrusted if they come from your users: they are
escaped in the default template, but remote fetching (`pdf.remote_enabled`) lets
dompdf request any URL it is given, and local files are readable only below the
`pdf.chroot` directories. See the "Security" section of the README.
