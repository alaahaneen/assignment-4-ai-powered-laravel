### after-probe

| Probe | Method | URI | HTTP status |
|---|---|---|---|
| IDOR read: Evil owner opens Acme contact edit page | GET | `/contacts/1/edit` | 404 |
| IDOR write: Evil owner renames Acme contact | PUT | `/contacts/1` | 404 |
| IDOR delete: Evil owner deletes Acme organization | DELETE | `/organizations/64` | 404 |
| IDOR: Evil owner edits Acme owner account (John) | GET | `/users/1/edit` | 404 |
| Takeover: Evil owner resets Acme owner (John) password | PUT | `/users/1` | 404 |
| Privilege: non-owner Acme user creates an owner user | POST | `/users` | 403 |
| Privilege: non-owner Acme user promotes self to owner | PUT | `/users/8` | 403 |
| Image endpoint without login | GET | `/img/users/none.jpg` | 500 |
| CSRF: POST /contacts with no token | POST | `/contacts` | 419 |

Side effects observed: contact first_name `Tina` -> `Tina`; Acme org soft-deleted by attacker: no; non-owner became owner: no; attacker can log in as John with new password: no
