### after-seed  (warm p50 of 6 runs, peak mem 24 MB)

| Route | Status | p50 ms | max ms | Queries | DB ms | Max repeated SQL | Payload KB |
|---|---|---|---|---|---|---|---|
| `/` | 200 | 0.5 | 0.69 | 1 | 0.01 | 1 | 0.3 |
| `/organizations` | 200 | 0.78 | 0.86 | 3 | 0.05 | 1 | 2.6 |
| `/organizations?search=a` | 200 | 0.79 | 0.84 | 3 | 0.05 | 1 | 2.5 |
| `/organizations/1/edit` | 200 | 0.69 | 0.73 | 3 | 0.05 | 1 | 0.7 |
| `/organizations/create` | 200 | 0.49 | 0.49 | 1 | 0.01 | 1 | 0.4 |
| `/contacts` | 200 | 0.94 | 1.13 | 4 | 0.07 | 1 | 2.9 |
| `/contacts?search=a` | 200 | 1.04 | 1.06 | 4 | 0.1 | 1 | 3.1 |
| `/contacts/1/edit` | 200 | 0.7 | 0.82 | 3 | 0.05 | 1 | 4.3 |
| `/contacts/create` | 200 | 0.61 | 3.07 | 2 | 0.04 | 1 | 4 |
| `/users` | 200 | 0.64 | 0.67 | 2 | 0.03 | 1 | 1.1 |
| `/users/1/edit` | 200 | 0.59 | 2.49 | 2 | 0.02 | 1 | 0.5 |
| `/reports` | 200 | 0.49 | 0.53 | 1 | 0.01 | 1 | 0.3 |

### after-scaled  (warm p50 of 6 runs, peak mem 32 MB)

| Route | Status | p50 ms | max ms | Queries | DB ms | Max repeated SQL | Payload KB |
|---|---|---|---|---|---|---|---|
| `/` | 200 | 0.5 | 0.7 | 1 | 0.01 | 1 | 0.3 |
| `/organizations` | 200 | 1.46 | 1.48 | 3 | 0.71 | 1 | 2.8 |
| `/organizations?search=a` | 200 | 0.96 | 0.98 | 3 | 0.23 | 1 | 2.5 |
| `/organizations/1/edit` | 200 | 0.76 | 0.82 | 3 | 0.05 | 1 | 1.3 |
| `/organizations/create` | 200 | 0.48 | 0.51 | 1 | 0.01 | 1 | 0.4 |
| `/contacts` | 200 | 3.84 | 4.06 | 4 | 2.75 | 1 | 3.2 |
| `/contacts?search=a` | 200 | 5.78 | 6.02 | 4 | 4.56 | 1 | 3.3 |
| `/contacts/1/edit` | 200 | 3.81 | 4.21 | 3 | 1.28 | 1 | 151.7 |
| `/contacts/create` | 200 | 3.71 | 4.18 | 2 | 1.21 | 1 | 151.5 |
| `/users` | 200 | 0.64 | 0.65 | 2 | 0.03 | 1 | 1.1 |
| `/users/1/edit` | 200 | 0.6 | 0.7 | 2 | 0.02 | 1 | 0.5 |
| `/reports` | 200 | 0.48 | 0.51 | 1 | 0.01 | 1 | 0.3 |
