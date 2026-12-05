/**
 * MRK Digital CRM -> Google Sheets snapshot sync.
 * Add this as a NEW file named CrmSync.gs to the existing Apps Script project.
 * Do not replace Code.gs (Fitness backup) or Hub.gs (automation menu).
 *
 * Script Properties:
 *   SPREADSHEET_ID       Existing Google Sheet ID
 *   LARAVEL_CRM_FEED_URL https://YOUR-DOMAIN/api/integrations/mrk-crm-feed
 *   MRK_CRM_SYNC_TOKEN   Same 40+ character random token as Laravel MRK_CRM_SHEETS_TOKEN
 *
 * After setting properties, run setupMrkCrmSync() once and authorize.
 * A 5-minute trigger refreshes only the four MRK CRM tabs.
 */

function setupMrkCrmSync() {
  const props = PropertiesService.getScriptProperties();
  ['SPREADSHEET_ID', 'LARAVEL_CRM_FEED_URL', 'MRK_CRM_SYNC_TOKEN'].forEach(function (key) {
    if (!props.getProperty(key)) throw new Error('Missing Script Property: ' + key);
  });

  // Verify credentials and feed format before installing the recurring trigger.
  syncMrkCrmSheets_();

  ScriptApp.getProjectTriggers().forEach(function (trigger) {
    if (trigger.getHandlerFunction() === 'syncMrkCrmSheets') {
      ScriptApp.deleteTrigger(trigger);
    }
  });
  ScriptApp.newTrigger('syncMrkCrmSheets').timeBased().everyMinutes(5).create();
}

function syncMrkCrmSheets() {
  syncMrkCrmSheets_();
}

function syncMrkCrmSheets_() {
  const props = PropertiesService.getScriptProperties();
  const spreadsheetId = props.getProperty('SPREADSHEET_ID');
  const feedUrl = props.getProperty('LARAVEL_CRM_FEED_URL');
  const token = props.getProperty('MRK_CRM_SYNC_TOKEN');
  if (!spreadsheetId || !feedUrl || !token) throw new Error('CRM sync Script Properties are incomplete.');

  const response = UrlFetchApp.fetch(feedUrl, {
    method: 'get',
    headers: { Authorization: 'Bearer ' + token, Accept: 'application/json' },
    muteHttpExceptions: true
  });
  const status = response.getResponseCode();
  if (status !== 200) throw new Error('Laravel CRM feed returned HTTP ' + status);

  const payload = JSON.parse(response.getContentText());
  if (payload.schema_version !== 1) throw new Error('Unsupported CRM feed schema.');

  const ss = SpreadsheetApp.openById(spreadsheetId);
  writeMrkCrmTab_(ss, 'CRM Leads', payload.leads, [
    'id','name','email','phone','project_type','message','status','customer_id','created_at','updated_at'
  ]);
  writeMrkCrmTab_(ss, 'CRM Customers', payload.customers, [
    'id','name','email','phone','company','source','status','priority','notes',
    'last_contacted_at','next_follow_up_at','created_at','updated_at'
  ]);
  writeMrkCrmTab_(ss, 'CRM Work Orders', payload.work_orders, [
    'id','reference','customer_id','customer_name','customer_phone','service_name',
    'description','status','government_fee','service_fee','total_amount','paid_amount',
    'due_date','notes','created_at','updated_at'
  ]);
  writeMrkCrmTab_(ss, 'CRM Cashbook', payload.cash_transactions, [
    'id','type','category','description','amount','transaction_date',
    'customer_id','work_order_id','created_at','updated_at'
  ]);

  const log = ss.getSheetByName('CRM Sync Log') || ss.insertSheet('CRM Sync Log');
  if (log.getLastRow() === 0) log.appendRow(['Synced At','Leads','Customers','Work Orders','Cash Transactions','Result']);
  log.appendRow([
    new Date(), payload.leads.length, payload.customers.length,
    payload.work_orders.length, payload.cash_transactions.length, 'SUCCESS'
  ]);
}

function writeMrkCrmTab_(ss, tabName, records, fields) {
  if (!Array.isArray(records)) throw new Error('Invalid data for ' + tabName);
  const sheet = ss.getSheetByName(tabName) || ss.insertSheet(tabName);
  const rows = records.map(function (record) {
    return fields.map(function (field) {
      const value = record[field];
      if (value === null || value === undefined) return '';
      if (typeof value === 'string' && /^[=+@\\-]/.test(value)) return "'" + value;
      return value;
    });
  });
  // Only CRM-owned tabs are refreshed; existing Fitness/Hub tabs are untouched.
  sheet.clearContents();
  sheet.getRange(1, 1, 1, fields.length).setValues([fields]);
  if (rows.length) sheet.getRange(2, 1, rows.length, fields.length).setValues(rows);
  sheet.setFrozenRows(1);
  sheet.getRange(1, 1, 1, fields.length).setFontWeight('bold');
  sheet.autoResizeColumns(1, fields.length);
}
