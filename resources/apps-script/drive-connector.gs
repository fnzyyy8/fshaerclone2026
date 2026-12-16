/**
 * JARS – Google Drive connector ({{NAME}}).
 *
 * Paste this whole file into a new project at https://script.google.com while signed in as
 * {{EMAIL}}, then Deploy > New deployment > Web app:
 *   Execute as: Me      Who has access: Anyone
 * and paste the Web app URL into JARS. Only requests signed with TOKEN are accepted.
 * Files are saved in the folder "{{FOLDER}}" of this account's Drive.
 */
const TOKEN = '{{TOKEN}}';
const ROOT_NAME = '{{FOLDER}}';
const MAX_AGE_SECONDS = 300;

function doPost(e) {
  try {
    const req = JSON.parse(e.postData.contents);
    verify_(req);
    const payload = JSON.parse(req.payload || '{}');
    if (req.action === 'ping') {
      const root = root_();
      return json_({ ok: true, email: Session.getEffectiveUser().getEmail(), folder_id: root.getId(), folder_url: root.getUrl() });
    }
    if (req.action === 'upload') return json_(upload_(payload));
    if (req.action === 'sheet') return json_(sheet_(payload));
    return json_({ ok: false, error: 'Aksi tidak dikenal: ' + req.action });
  } catch (err) {
    return json_({ ok: false, error: String((err && err.message) || err) });
  }
}

function doGet() {
  return json_({ ok: true, service: 'JARS Drive connector' });
}

/** HMAC-SHA256 of "ts.action.payload" with TOKEN; requests older than MAX_AGE_SECONDS are refused. */
function verify_(req) {
  const ts = Number(req.ts);
  if (!ts || Math.abs(Date.now() / 1000 - ts) > MAX_AGE_SECONDS) throw new Error('Request kedaluwarsa');
  const raw = Utilities.computeHmacSha256Signature(req.ts + '.' + req.action + '.' + (req.payload || ''), TOKEN);
  const sig = raw.map(function (b) { return ('0' + (b & 0xff).toString(16)).slice(-2); }).join('');
  if (sig !== req.sig) throw new Error('Token tidak cocok');
}

function root_() {
  const props = PropertiesService.getScriptProperties();
  const id = props.getProperty('ROOT_ID');
  if (id) {
    try { return DriveApp.getFolderById(id); } catch (e) { /* removed: make a new one */ }
  }
  const folder = DriveApp.createFolder(ROOT_NAME);
  props.setProperty('ROOT_ID', folder.getId());
  return folder;
}

function folderPath_(parts) {
  let folder = root_();
  (parts || []).forEach(function (name) {
    const found = folder.getFoldersByName(name);
    folder = found.hasNext() ? found.next() : folder.createFolder(name);
  });
  return folder;
}

/** Saves a file (base64) in path/, replacing a file of the same name. */
function upload_(p) {
  const folder = folderPath_(p.path);
  const old = folder.getFilesByName(p.name);
  while (old.hasNext()) old.next().setTrashed(true);
  const file = folder.createFile(Utilities.newBlob(Utilities.base64Decode(p.data), p.mime, p.name));
  return { ok: true, file_id: file.getId(), file_url: file.getUrl() };
}

/**
 * Writes the spreadsheet path/name (created when missing): one tab per entry of sheets
 * [{title, headings, rows}], every value as text. Tabs not in the list are left alone.
 */
function sheet_(p) {
  const folder = folderPath_(p.path);
  const found = folder.getFilesByName(p.name);
  let ss;
  if (found.hasNext()) {
    ss = SpreadsheetApp.open(found.next());
  } else {
    ss = SpreadsheetApp.create(p.name);
    DriveApp.getFileById(ss.getId()).moveTo(folder);
  }
  const sheets = p.sheets || [{ title: 'Data', headings: p.headings, rows: p.rows }];
  sheets.forEach(function (s, i) {
    let tab = ss.getSheetByName(s.title);
    if (!tab) {
      const first = ss.getSheets()[0];
      // A new spreadsheet has one empty "Sheet1": reuse it for the first tab.
      tab = i === 0 && ss.getSheets().length === 1 && first.getLastRow() === 0 ? first.setName(s.title) : ss.insertSheet(s.title);
    }
    const values = [s.headings].concat(s.rows || []);
    tab.clearContents();
    tab.getRange(1, 1, values.length, s.headings.length).setNumberFormat('@').setValues(values);
    tab.getRange(1, 1, 1, s.headings.length).setFontWeight('bold').setFontColor('#ffffff').setBackground('#1e3a8a');
    tab.setFrozenRows(1);
  });
  return { ok: true, file_id: ss.getId(), file_url: ss.getUrl() };
}

function json_(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}
