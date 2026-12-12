### before-seed  (warm p50 of 6 runs, peak mem 24 MB)

| Route | Status | p50 ms | max ms | Queries | DB ms | Max repeated SQL | Payload KB |
|---|---|---|---|---|---|---|---|
| `/` | 200 | 0.53 | 0.7 | 1 | 0.01 | 1 | 0.3 |
| `/organizations` | 200 | 0.94 | 1.22 | 3 | 0.08 | 1 | 2.6 |
| `/organizations?search=a` | 200 | 0.98 | 2.95 | 3 | 0.11 | 1 | 2.5 |
| `/organizations/1/edit` | 200 | 0.77 | 0.85 | 3 | 0.04 | 1 | 0.7 |
| `/organizations/create` | 200 | 0.57 | 0.69 | 1 | 0.01 | 1 | 0.4 |
| `/contacts` | 200 | 1.34 | 1.42 | 4 | 0.09 | 1 | 2.9 |
| `/contacts?search=a` | 200 | 1.4 | 1.87 | 4 | 0.15 | 1 | 3.1 |
| `/contacts/1/edit` | 200 | 1.36 | 1.45 | 3 | 0.14 | 1 | 4.3 |
| `/contacts/create` | 200 | 1.15 | 1.22 | 2 | 0.12 | 1 | 4 |
| `/users` | 200 | 0.69 | 0.8 | 2 | 0.03 | 1 | 1.1 |
| `/users/1/edit` | 200 | 0.85 | 2.1 | 2 | 0.03 | 1 | 0.5 |
| `/reports` | 200 | 0.72 | 2.02 | 1 | 0.01 | 1 | 0.3 |

### before-scaled  (warm p50 of 6 runs, peak mem 40 MB)

| Route | Status | p50 ms | max ms | Queries | DB ms | Max repeated SQL | Payload KB |
|---|---|---|---|---|---|---|---|
| `/` | 200 | 0.63 | 0.73 | 1 | 0.01 | 1 | 0.3 |
| `/organizations` | 200 | 1.34 | 1.54 | 3 | 0.55 | 1 | 2.8 |
| `/organizations?search=a` | 200 | 1.18 | 1.28 | 3 | 0.45 | 1 | 2.5 |
| `/organizations/1/edit` | 200 | 0.78 | 0.84 | 3 | 0.04 | 1 | 1.3 |
| `/organizations/create` | 200 | 0.47 | 0.47 | 1 | 0.01 | 1 | 0.4 |
| `/contacts` | 200 | 8.84 | 9.66 | 4 | 6.5 | 1 | 3.2 |
| `/contacts?search=a` | 200 | 11.54 | 11.95 | 4 | 10.68 | 1 | 3.3 |
| `/contacts/1/edit` | 200 | 28.67 | 29.47 | 3 | 5.1 | 1 | 151.7 |
| `/contacts/create` | 200 | 37.72 | 43.28 | 2 | 5.2 | 1 | 151.5 |
| `/users` | 200 | 0.66 | 0.71 | 2 | 0.03 | 1 | 1.1 |
| `/users/1/edit` | 200 | 0.67 | 0.68 | 2 | 0.02 | 1 | 0.5 |
| `/reports` | 200 | 0.53 | 1.98 | 1 | 0.01 | 1 | 0.3 |
