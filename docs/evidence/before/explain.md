### EXPLAIN QUERY PLAN (scaled copy: 5,000 orgs / 50,000 contacts)

```
-- contacts index page
QUERY PLAN
|--SEARCH contacts USING INDEX contacts_account_id_index (account_id=?)
`--USE TEMP B-TREE FOR ORDER BY
-- organizations index page / dropdown
QUERY PLAN
|--SEARCH organizations USING INDEX organizations_account_id_index (account_id=?)
`--USE TEMP B-TREE FOR ORDER BY
```
