# Manual tests against production

Run these once the app is deployed (README, "Production deploy checklist"). Use the **production** Pixelforge key, so its usage report contains only these generations. Keywords are case-insensitive and can go anywhere in the prompt ([docs/SPEC.md](SPEC.md), "Testing").

## Before

- [ ] Register a user on `https://<your-domain>` and log in.
- [ ] `/generate` loads and shows an estimate.
- [ ] "Send test event" in the Pixelforge dashboard answers 2xx.

## Generations

Submit each row from `/generate`, then follow it on `/history` (it reloads every 3 s while anything is pending). Submitting is limited to 10 per minute per user (DECISIONS #51): do not send them all at once. Reference images are any public `https` image URLs.

| # | Prompt | Size | Quality | Reference images | Expected |
|---|---|---|---|---|---|
| 1 | `a red kite [succeed]` | 1024x1024 | low | 0 | `succeeded`, charge shown, image link |
| 2 | `a lighthouse at dawn [succeed]` | 1536x1024 | medium | 1 | `succeeded`, charge shown |
| 3 | `a forest path in fog [succeed]` | 1024x1536 | high | 4 | `succeeded`, charge shown |
| 4 | `a cat 🐱 on a sofa [succeed]` | 1024x1024 | medium | 0 | `succeeded`; the estimate counts the emoji as one character (#17) |
| 5 | `a quiet harbour` (no keyword) | 1024x1024 | medium | 0 | Usually `succeeded`; Pixelforge may fail it at random (SPEC), then $0 |
| 6 | `a banned scene [blocked]` | 1024x1024 | low | 0 | Row ends `failed` with a readable message, $0, no ledger row. Nothing was created at Pixelforge |
| 7 | `a busy city [overloaded]` | 1024x1024 | low | 0 | Retried with the same `Idempotency-Key`; after 5 attempts (about a minute, #37, #43) `failed` with a readable message, $0, no ledger row |
| 8 | `a broken machine [fail]` | 1024x1024 | low | 0 | `failed` with a readable message, $0, no ledger row |
| 9 | `twin events [duplicate]` | 1024x1024 | low | 0 | `succeeded`, charged once (see the query below) |
| 10 | `a slow river [slow]` | 1024x1024 | low | 0 | Stays `processing` 60 to 90 s, then `succeeded` |

Then, with the generations above finished:

- [ ] **Four at once.** Send three `[slow]` prompts and one more right after (concurrency limit 3). The fourth waits, without failing, up to about 10 minutes (#14), and then `succeeded`.
- [ ] **Resend an event.** In the Pixelforge dashboard resend an event of a finished generation. Nothing changes: no new `charge`, and the generation is unchanged (the event is deduplicated).

### `[duplicate]` charges once

Find the generation id of row 9 (it is the `id` of the newest row in `generations`), then run in `psql` on the production database (`docker compose -f web/compose.prod.yaml exec pgsql psql -U <DB_USERNAME> <DB_DATABASE>`):

```sql
SELECT type, amount_nanodollars
FROM ledger_entries
WHERE generation_id = '<generation-uuid>'
ORDER BY type;
```

Expected: exactly two rows, one `charge` and one `provider_cost`. The `charge` is the `provider_cost` × 1.25 rounded up to the nanodollar.

## Final reconciliation

The sum of `provider_cost` in the ledger per UTC day must equal what Pixelforge billed for the key, to the nanodollar.

1. Sum per UTC day (`occurred_at` is the provider's `completed_at`, in UTC, #58):

   ```sql
   SELECT occurred_at::date AS day, SUM(amount_nanodollars) AS provider_cost_nanodollars
   FROM ledger_entries
   WHERE type = 'provider_cost'
   GROUP BY occurred_at::date
   ORDER BY day;
   ```

2. Ask Pixelforge for the same days, with the production key read from an environment variable:

   Read the key without echoing it, so it stays out of the shell history:

   ```bash
   read -rs PIXELFORGE_API_KEY && export PIXELFORGE_API_KEY
   curl "https://pixelforge.promptedit.dev/v1/usage?start_date=<YYYY-MM-DD>&end_date=<YYYY-MM-DD>" \
     -H "Authorization: Bearer $PIXELFORGE_API_KEY"
   ```

3. Compare: remove the dot from `total.cost_usd` (it has nine decimals, so the digits are nanodollars) and drop leading zeros; for example `"0.046125000"` is `46125000`. It must equal the sum of the query over the same days. Compare as strings or integers, never rounded.

If they differ, check:

- [ ] The production key was used outside production (local runs, another environment): that usage is in the report but not in this database.
- [ ] Rows are still `queued` or `processing`: wait for them to finish, then compare again.
- [ ] A warning in the log about a generation that failed here but succeeded at Pixelforge (DECISIONS #59): its cost is billed but has no `provider_cost` row.
- [ ] The date range misses a UTC day: the billing day is `completed_at` in UTC, not the creation day, and a generation can finish on the next day.
