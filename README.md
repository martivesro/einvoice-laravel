# einvoice-laravel

> **Placeholder.** Nothing is implemented yet. Do not install this package.

The planned Laravel bridge for [martive/einvoice](https://github.com/martivesro/einvoice), a PHP library that reads European e-invoices (EN 16931 / Peppol BIS Billing 3.0).

Planned:

- a service provider that registers `InvoiceReader` in the container
- a publishable config file (largest accepted document size)
- a validation rule for uploaded e-invoice files

Until then, use the core library directly; it has no framework dependency. Symfony users have [martive/einvoice-symfony](https://github.com/martivesro/einvoice-symfony).

## Licence

MIT. See [LICENSE](LICENSE).

---

Built by [Martive](https://martive.sk), the team behind Filetica.
