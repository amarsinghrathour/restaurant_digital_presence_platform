# Sprint 0 · Engineering foundation

Started 2026-11-30 from `37b189d`. Goal is a repeatable MySQL verification pipeline and a maintained release plan.

| Engineer | Assignment |
| --- | --- |
| Principal | Roadmap, integration and release review |
| Architecture | Current architecture, dependency boundaries and extension patterns |
| CI | MySQL workflow and local parity checks |
| Security review | Defensive review of membership, MFA, media and public boundaries |

## Decisions

- Use MySQL 8.4 for application development and CI. Preserve SQLite as the fast local test default while running schema and authorization checks on MySQL in CI.
- Keep current user-facing URLs and Filament guards through the foundation sprint.
- Require a journal handoff and a reproducible verification command for each completed stage.

## Release evidence

The integrated foundation includes the [architecture blueprint](../Project_Architecture_Blueprint.md), the [CI handoff](foundation-ci.md), and the [security review](foundation-security.md). The principal review added explicit restaurant guard selection, scalar category validation, and serialization protection for platform MFA material. The six local tests cover these changes alongside onboarding, publication, QR redirection and tenant isolation.

## Open release risks

Carry operation-level authorization, revocation and the full MFA challenge and Livewire lifecycle coverage into Stage 1. Track request bounds, public traffic budgets, media replacement consistency and staging TLS against the later menu and production gates. The [first GitHub Actions run](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/actions/runs/46481235029) completed successfully on the foundation commit.
