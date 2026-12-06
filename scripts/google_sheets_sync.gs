/**
 * TutorBuddy → Google Sheets auto-sync
 *
 * MUST be opened from THIS spreadsheet:
 *   Extensions → Apps Script  (not a standalone script project)
 *
 * Setup:
 * 1. In your TutorBuddy Database sheet: Extensions → Apps Script
 * 2. Paste this file → Save
 * 3. Deploy → New deployment → Web app
 *    - Execute as: Me
 *    - Who has access: Anyone
 * 4. Copy the Web App URL ending in /exec
 * 5. Railway Variables:
 *      SHEETS_WEBHOOK_URL=<that URL>
 *      SHEETS_SYNC_ENABLED=true
 */

var SHEET_HEADERS = {
  Users: ['Action', 'User ID', 'Full Name', 'Email', 'Role', 'Program', 'Semester', 'Approved', 'Logged At'],
  Requests: ['Action', 'Request ID', 'Tutee ID', 'Tutor ID', 'Subject', 'Date', 'Start', 'End', 'Status', 'Type', 'Logged At'],
  Sessions: ['Action', 'Session ID', 'Group ID', 'Tutor ID', 'Tutee ID', 'Subject', 'Date', 'Start', 'End', 'Venue', 'Status', 'Logged At'],
  ExamResults: ['Action', 'Role', 'User ID', 'Peer ID', 'Subject', 'Program', 'Exam', 'Pre Grade', 'Post Grade', 'Hours', 'Exam Date', 'Logged At']
};

function getSpreadsheet_() {
  var ss = SpreadsheetApp.getActiveSpreadsheet();
  if (ss) return ss;
  // Fallback: set Script Property SPREADSHEET_ID = your sheet ID from the URL
  var id = PropertiesService.getScriptProperties().getProperty('SPREADSHEET_ID');
  if (id) return SpreadsheetApp.openById(id);
  throw new Error('No active spreadsheet. Open Apps Script from the Google Sheet (Extensions → Apps Script), or set script property SPREADSHEET_ID.');
}

function ensureSheet_(ss, sheetName) {
  var sheet = ss.getSheetByName(sheetName);
  if (!sheet) {
    sheet = ss.insertSheet(sheetName);
  }
  if (sheet.getLastRow() === 0 && SHEET_HEADERS[sheetName]) {
    sheet.appendRow(SHEET_HEADERS[sheetName]);
    sheet.getRange(1, 1, 1, SHEET_HEADERS[sheetName].length).setFontWeight('bold');
  }
  return sheet;
}

function doPost(e) {
  try {
    if (!e || !e.postData || !e.postData.contents) {
      return json_({ ok: false, error: 'Empty POST body' });
    }
    var data = JSON.parse(e.postData.contents);
    var sheetName = data.sheet || 'Log';
    var row = data.row || [];
    var ss = getSpreadsheet_();
    var sheet = ensureSheet_(ss, sheetName);
    sheet.appendRow(row);
    return json_({ ok: true, sheet: sheetName, rows: sheet.getLastRow() });
  } catch (err) {
    return json_({ ok: false, error: String(err) });
  }
}

function doGet() {
  try {
    var ss = getSpreadsheet_();
    return ContentService
      .createTextOutput('TutorBuddy Sheets sync is live for: ' + ss.getName())
      .setMimeType(ContentService.MimeType.TEXT);
  } catch (err) {
    return ContentService
      .createTextOutput('TutorBuddy Sheets sync ERROR: ' + String(err))
      .setMimeType(ContentService.MimeType.TEXT);
  }
}

function json_(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

/** Run once in the editor to verify writing works */
function testWrite() {
  var ss = getSpreadsheet_();
  var sheet = ensureSheet_(ss, 'Users');
  sheet.appendRow(['test', '0', 'Ping', 'test@example.com', 'admin', '-', '0', '1', new Date().toISOString()]);
}
