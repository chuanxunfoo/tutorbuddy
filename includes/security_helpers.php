<?php
/**
 * Passwords (bcrypt with transparent MD5 upgrade), safe uploads, and DB backup export.
 */

function tb_password_hash($plain) {
    return password_hash((string)$plain, PASSWORD_DEFAULT);
}

function tb_password_is_legacy_md5($stored) {
    return (bool)preg_match('/^[a-f0-9]{32}$/i', (string)$stored);
}

/** Accepts bcrypt/argon hashes and legacy MD5 (so existing accounts keep working). */
function tb_password_verify($plain, $stored) {
    $stored = (string)$stored;
    if ($stored === '') return false;
    if (tb_password_is_legacy_md5($stored)) {
        return hash_equals(strtolower($stored), md5((string)$plain));
    }
    return password_verify((string)$plain, $stored);
}

function tb_password_needs_upgrade($stored) {
    $stored = (string)$stored;
    if (tb_password_is_legacy_md5($stored)) return true;
    return password_needs_rehash($stored, PASSWORD_DEFAULT);
}

/** After a successful login, silently replace MD5 with bcrypt. */
function tb_password_upgrade_if_needed($conn, $user_id, $plain, $stored) {
    if (!tb_password_needs_upgrade($stored)) return;
    $new = tb_password_hash($plain);
    $u = $conn->prepare("UPDATE users SET password=? WHERE user_id=?");
    if ($u) {
        $uid = (int)$user_id;
        $u->bind_param("si", $new, $uid);
        $u->execute();
        $u->close();
    }
}

/**
 * Validate and store a profile photo. Returns array(ok, filename_or_error).
 */
function tb_save_profile_upload($file, $prefix, $user_id, $uploadDir) {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return array(false, 'Upload failed. Please try again.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return array(false, 'Invalid upload.');
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        return array(false, 'Photo must be under 3 MB.');
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info) {
        return array(false, 'File is not a valid image.');
    }
    $allowed = array(
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
    );
    if (defined('IMAGETYPE_WEBP')) $allowed[IMAGETYPE_WEBP] = 'webp';
    if (!isset($allowed[$info[2]])) {
        return array(false, 'Use JPG, PNG, GIF, or WEBP images only.');
    }
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0775, true);
    $name = $prefix . '_' . (int)$user_id . '_' . time() . '.' . $allowed[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], rtrim($uploadDir, '/\\') . '/' . $name)) {
        return array(false, 'Could not save the photo on the server.');
    }
    return array(true, $name);
}

/** Stream a full SQL backup (schema + data) for all tables. */
function tb_stream_database_backup($conn, $dbName) {
    $stamp = date('Ymd_His');
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="tutorbuddy_backup_' . $stamp . '.sql"');
    header('Cache-Control: no-store');

    echo "-- TutorBuddy backup {$stamp}\n";
    echo "-- Database: {$dbName}\n";
    echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

    $tables = array();
    $res = $conn->query("SHOW TABLES");
    if ($res) {
        while ($row = $res->fetch_row()) $tables[] = $row[0];
    }

    foreach ($tables as $table) {
        $safe = '`' . str_replace('`', '``', $table) . '`';
        $cr = $conn->query("SHOW CREATE TABLE $safe");
        if ($cr && ($c = $cr->fetch_row())) {
            echo "DROP TABLE IF EXISTS $safe;\n" . $c[1] . ";\n\n";
        }
        $data = $conn->query("SELECT * FROM $safe", MYSQLI_USE_RESULT);
        if ($data) {
            while ($r = $data->fetch_assoc()) {
                $vals = array();
                foreach ($r as $v) {
                    $vals[] = ($v === null) ? 'NULL' : "'" . $conn->real_escape_string((string)$v) . "'";
                }
                echo "INSERT INTO $safe VALUES (" . implode(',', $vals) . ");\n";
            }
            $data->free();
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n";
}
