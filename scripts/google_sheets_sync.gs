/**
 * TutorBuddy → Google Sheets auto-sync
 *
 * Setup (5 minutes):
 * 1. Create a Google Spreadsheet named "TutorBuddy Data"
 * 2. Extensions → Apps Script → paste this file → Save
 * 3. Deploy → New deployment → Web app
 *    - Execute as: Me
 *    - Who has access: Anyone
 * 4. Copy the Web App URL into your .env as SHEETS_WEBHOOK_URL
 * 5. Set SHEETS_SYNC_ENABLED=true
 *
 * The spreadsheet is private to your Google account.
 * Only people you share the Sheet with can see the data.
 * Students never get this URL.
 */

var SHEET_HEADERS = {
  Users: ['Action', 'User ID', 'Full Name', 'Email', 'Role', 'Program', 'Semester', 'Approved', 'Logged At'],
  Requests: ['Action', 'Request ID', 'Tutee ID', 'Tutor ID', 'Subject', 'Date', 'Start', 'End', 'Status', 'Type', 'Logged At'],
  Sessions: ['Action', 'Session ID', 'Group ID', 'Tutor ID', 'Tutee ID', 'Subject', 'Date', 'Start', 'End', 'Venue', 'Status', 'Logged At'],
  ExamResults: ['Action', 'Role', 'User ID', 'Peer ID', 'Subject', 'Program', 'Exam', 'Pre Grade', 'Post Grade', 'Hours', 'Exam Date', 'Logged At']
};

function doPost(e) {
  try {
    var data = JSON.parse(e.postData.contents);
    var sheetName = data.sheet || 'Log';
    var row = data.row || [];
    var ss = SpreadsheetApp.getActiveSpreadsheet();
    var sheet = ss.getSheetByName(sheetName);
    if (!sheet) {
      sheet = ss.insertSheet(sheetName);
      if (SHEET_HEADERS[sheetName]) {
        sheet.appendRow(SHEET_HEADERS[sheetName]);
        sheet.getRange(1, 1, 1, SHEET_HEADERS[sheetName].length).setFontWeight('bold');
      }
    }
    if (sheet.getLastRow() === 0 && SHEET_HEADERS[sheetName]) {
      sheet.appendRow(SHEET_HEADERS[sheetName]);
    }
    sheet.appendRow(row);
    return ContentService.createTextOutput(JSON.stringify({ ok: true }))
      .setMimeType(ContentService.MimeType.JSON);
  } catch (err) {
    return ContentService.createTextOutput(JSON.stringify({ ok: false, error: String(err) }))
      .setMimeType(ContentService.MimeType.JSON);
  }
}

function doGet() {
  return ContentService.createTextOutput('TutorBuddy Sheets sync is live. POST JSON to append rows.');
}
