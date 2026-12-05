# MRK CRM Google Sheets Sync

This is an additive integration. It does not replace or edit the existing Fitness backup `Code.gs` or the `Hub.gs` automation menu.

## Data flow
- Website customers/leads/orders/cash transactions are stored in Laravel/MySQL.
- Apps Script reads a protected, read-only JSON snapshot from Laravel every 5 minutes.
- The script refreshes only these dedicated tabs: `CRM Leads`, `CRM Customers`, `CRM Work Orders`, `CRM Cashbook`, and appends a `CRM Sync Log`.
- Existing spreadsheet tabs (including Fitness backup and Hub tabs) are not cleared or modified.

## Laravel deployment configuration
Add a random secret of at least 40 characters to the production Laravel `.env`:
```dotenv
MRK_CRM_SHEETS_TOKEN=PASTE_A_LONG_RANDOM_SECRET_HERE
```
Never commit the real secret or share it in chat. The app config reads it from `services.mrk_crm_sheets.token`.

The endpoint is:
`https://YOUR-LARAVEL-DOMAIN/api/integrations/mrk-crm-feed`

## Apps Script setup (one-time)
1. Open the Apps Script project already bound to the MRK spreadsheet.
2. Add a **new** script file named `CrmSync` and paste `CrmSync.gs`.
3. In Project Settings → Script properties, set:
   - `SPREADSHEET_ID`: keep the existing value; do not replace it.
   - `LARAVEL_CRM_FEED_URL`: the endpoint URL above.
   - `MRK_CRM_SYNC_TOKEN`: exactly the same secret as Laravel `MRK_CRM_SHEETS_TOKEN`.
4. Select `setupMrkCrmSync` and click Run once. Approve the requested Apps Script permissions.
5. Check the five CRM tabs and `CRM Sync Log`.

## Security and operation
- The endpoint requires HTTPS and a Bearer token; it is read-only and returns only CRM business fields.
- The sync intentionally excludes free-text enquiry messages, customer notes, and work-order notes/descriptions to reduce accidental transfer of sensitive details. Do not store CNIC, OTPs, passwords, bank details, identity document scans, or other sensitive credentials in this CRM sync.
- Laravel/MySQL remains the authoritative database. Sheets is a reporting mirror, not the primary backup.
- The five-minute trigger can be removed from Apps Script Triggers; running setup again replaces only this sync's duplicate trigger.
- Deploy this Laravel branch before running Apps Script setup. The branch/PR alone does not update the live website.
