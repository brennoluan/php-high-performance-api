## Summary
Briefly describe the motivation and architectural scope of this change.

## Checklist
- [ ] `declare(strict_types=1);` present in all modified/new PHP files
- [ ] `make format-check` passes with 0 diffs
- [ ] `make analyse` (PHPStan `level: max`) passes with 0 errors
- [ ] `make test` passes (Unit, Integration, Functional, Concurrency)
- [ ] Zero mutable per-request state introduced on singleton services
- [ ] Pooled resources released in `finally` blocks
- [ ] Prometheus metric labels remain strictly bounded
- [ ] Documentation / ADRs updated if architectural behavior changed
