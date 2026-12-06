/**
 * TutorBuddy → Google Sheets (full admin workbook)
 *
 * Open FROM your spreadsheet: Extensions → Apps Script → paste → Save
 * Deploy → New deployment → Web app
 *   Execute as: Me
 *   Who has access: Anyone
 * Copy /exec URL into Railway: SHEETS_WEBHOOK_URL + SHEETS_SYNC_ENABLED=true
 *
 * Supports:
 *  - mode "replace": wipe a tab and write headers + all rows (full snapshot)
 *  - mode "append": add one live event row
 */

var SHEET_HEADERS = {
  Users: ['User ID', 'Full Name', 'Email', 'Phone', 'Gender', 'Role', 'Program', 'Semester', 'Approved', 'Created At'],
  Tutor_Details: ['User ID', 'Full Name', 'Email', 'Program', 'Semester', 'Phone', 'Subjects', 'Results', 'Referee', 'Approved'],
  Tutee_Details: ['User ID', 'Full Name', 'Email', 'Program', 'Semester', 'Phone', 'Subjects Needed', 'Current Standing', 'Subject Teacher', 'Approved'],
  Availability: ['Week', 'Week Start', 'Week End', 'User ID', 'Full Name', 'Role', 'Slot Count', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
  Requests: ['Request ID', 'Status', 'Subject', 'Type', 'Tutor ID', 'Tutor Name', 'Tutee ID', 'Tutee Name', 'Preferred Date', 'Start', 'End', 'Session ID', 'Created At'],
  Sessions: ['Session ID', 'Group ID', 'Status', 'Subject', 'Tutor ID', 'Tutor Name', 'Tutee ID', 'Tutee Name', 'Date', 'Start', 'End', 'Venue', 'Attendance', 'Created At'],
  Exam_Results_Tutee: ['Result ID', 'Exam Date', 'Tutee ID', 'Tutee Name', 'Tutor ID', 'Tutor Name', 'Subject', 'Program', 'Exam', 'Pre Grade', 'Post Grade', 'Hours'],
  Exam_Results_Tutor: ['Result ID', 'Exam Date', 'Tutor ID', 'Tutor Name', 'Subject', 'Program', 'Exam', 'Pre Grade', 'Post Grade', 'Hours'],
  Tutor_Evaluations: ['Eval ID', 'Session ID', 'Tutor ID', 'Tutor Name', 'Tutee ID', 'Tutee Name', 'Punctuality', 'Helpfulness', 'Knowledge', 'Preparation', 'Comments', 'Created At'],
  Tutee_Evaluations: ['Eval ID', 'Session ID', 'Tutee ID', 'Tutee Name', 'Tutor ID', 'Tutor Name', 'Punctuality', 'Attentiveness', 'Questions', 'Interest', 'Understanding', 'Comments', 'Created At'],
  Analytics: ['Metric', 'Value', 'Notes'],
  // legacy append tabs
  ExamResults: ['Action', 'Role', 'User ID', 'Peer ID', 'Subject', 'Program', 'Exam', 'Pre Grade', 'Post Grade', 'Hours', 'Exam Date', 'Logged At']
};

function getSpreadsheet_() {
  var ss = SpreadsheetApp.getActiveSpreadsheet();
  if (ss) return ss;
  var id = PropertiesService.getScriptProperties().getProperty('SPREADSHEET_ID');
  if (id) return SpreadsheetApp.openById(id);
  throw new Error('Open Apps Script from the Google Sheet (Extensions → Apps Script), or set SPREADSHEET_ID.');
}

function ensureSheet_(ss, sheetName) {
  var sheet = ss.getSheetByName(sheetName);
  if (!sheet) sheet = ss.insertSheet(sheetName);
  return sheet;
}

function replaceSheet_(ss, sheetName, headers, rows) {
  var sheet = ensureSheet_(ss, sheetName);
  sheet.clear();
  var header = headers && headers.length ? headers : (SHEET_HEADERS[sheetName] || []);
  var data = [];
  if (header.length) data.push(header);
  if (rows && rows.length) {
    for (var i = 0; i < rows.length; i++) data.push(rows[i]);
  }
  if (data.length) {
    sheet.getRange(1, 1, data.length, data[0].length).setValues(data);
    if (header.length) {
      sheet.getRange(1, 1, 1, header.length).setFontWeight('bold');
      sheet.setFrozenRows(1);
    }
    try { sheet.autoResizeColumns(1, data[0].length); } catch (e) {}
  }
  return { sheet: sheetName, rows: rows ? rows.length : 0 };
}

function appendRow_(ss, sheetName, row) {
  var sheet = ensureSheet_(ss, sheetName);
  if (sheet.getLastRow() === 0 && SHEET_HEADERS[sheetName]) {
    sheet.appendRow(SHEET_HEADERS[sheetName]);
    sheet.getRange(1, 1, 1, SHEET_HEADERS[sheetName].length).setFontWeight('bold');
    sheet.setFrozenRows(1);
  }
  sheet.appendRow(row);
  return { sheet: sheetName, rows: sheet.getLastRow() };
}

function doPost(e) {
  try {
    if (!e || !e.postData || !e.postData.contents) {
      return json_({ ok: false, error: 'Empty POST body' });
    }
    var data = JSON.parse(e.postData.contents);
    var ss = getSpreadsheet_();
    var mode = data.mode || (data.rows ? 'replace' : 'append');
    var sheetName = data.sheet || 'Log';

    if (mode === 'replace') {
      var info = replaceSheet_(ss, sheetName, data.headers || SHEET_HEADERS[sheetName] || [], data.rows || []);
      return json_({ ok: true, mode: 'replace', sheet: info.sheet, rows: info.rows });
    }

    var row = data.row || [];
    var info2 = appendRow_(ss, sheetName, row);
    return json_({ ok: true, mode: 'append', sheet: info2.sheet, rows: info2.rows });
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
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}

function testWrite() {
  var ss = getSpreadsheet_();
  replaceSheet_(ss, 'Users', SHEET_HEADERS.Users, [
    ['0', 'Connection Probe', 'probe@tutorbuddy.local', '-', '-', 'admin', 'Admin', '0', '1', new Date().toISOString()]
  ]);
}
