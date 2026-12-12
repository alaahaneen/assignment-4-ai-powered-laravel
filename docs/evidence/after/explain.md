### EXPLAIN QUERY PLAN (scaled copy, after F5)

```
-- contacts index page
QUERY PLAN
`--SEARCH contacts USING INDEX contacts_account_name_index (account_id=?)
-- organizations index page / dropdown
QUERY PLAN
`--SEARCH organizations USING INDEX organizations_account_name_index (account_id=?)
```
