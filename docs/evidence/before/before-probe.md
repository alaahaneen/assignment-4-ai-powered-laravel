### before-probe

| Probe | Method | URI | HTTP status |
|---|---|---|---|
| IDOR read: Evil owner opens Acme contact edit page | GET | `/contacts/1/edit` | 200 |
| IDOR write: Evil owner renames Acme contact | PUT | `/contacts/1` | 303 |
| IDOR delete: Evil owner deletes Acme organization | DELETE | `/organizations/1` | 303 |
| IDOR: Evil owner edits Acme owner account (John) | GET | `/users/1/edit` | 200 |
| Takeover: Evil owner resets Acme owner (John) password | PUT | `/users/1` | 303 |
| Privilege: non-owner Acme user creates an owner user | POST | `/users` | 302 |
| Privilege: non-owner Acme user promotes self to owner | PUT | `/users/8` | 303 |
| Image endpoint without login | GET | `/img/users/none.jpg` | 500 |
| CSRF: POST /contacts with no token | POST | `/contacts` | 419 |

Side effects observed: contact first_name `Tina` -> `PWNED`; Acme org soft-deleted by attacker: YES; non-owner became owner: YES; attacker can log in as John with new password: YES
