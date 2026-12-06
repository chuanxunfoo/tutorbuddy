<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id'])) { exit("Unauthorized"); }

$tutor_id = (int)$_SESSION['user_id'];
$full_name = $_SESSION['full_name'];

// Verify they actually earned it
$stmt = $conn->prepare("SELECT certificate_code FROM tutor_certificates WHERE tutor_id = ?");
$stmt->bind_param("i", $tutor_id);
$stmt->execute();
$stmt->bind_result($code);
if (!$stmt->fetch()) { exit("Certificate not yet earned."); }
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <title>Certificate - <?php echo $full_name; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Pacifico&family=Inter:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body { margin: 0; padding: 0; background: #525659; display: flex; justify-content: center; align-items: center; min-height: 100vh; font-family: 'Inter', sans-serif; }
        
        /* A4 Landscape Dimensions */
        .page {
            width: 297mm;
            height: 210mm;
            background: white;
            padding: 10mm;
            box-sizing: border-box;
            position: relative;
        }

        .border-gold {
            border: 10px solid #d4af37;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            position: relative;
        }

        .inner-border {
            border: 2px solid #d4af37;
            width: calc(100% - 20px);
            height: calc(100% - 20px);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }

        .title { font-family: 'Playfair Display', serif; font-size: 60pt; color: #0f172a; margin: 0; }
        .subtitle { font-size: 18pt; color: #64748b; margin: 20pt 0; font-style: italic; }
        .name { font-family: 'Pacifico', cursive; font-size: 50pt; color: #2563eb; margin: 10pt 0; }
        .body-text { font-size: 14pt; color: #1e293b; max-width: 80%; line-height: 1.6; }
        
        .footer {
            position: absolute; bottom: 40pt; width: 80%;
            display: flex; justify-content: space-between; align-items: flex-end;
        }
        .signature { border-top: 2px solid #0f172a; width: 200pt; padding-top: 5pt; font-weight: bold; }
        .cert-id { font-family: monospace; font-size: 10pt; color: #94a3b8; }

        /* Print Override */
        @media print {
            body { background: none; }
            .no-print { display: none; }
            @page { size: landscape; margin: 0; }
        }

        .no-print-btn {
            position: fixed; top: 20px; right: 20px;
            padding: 15px 30px; background: #2563eb; color: white;
            border: none; border-radius: 10px; cursor: pointer; font-weight: bold;
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
        }
    </style>
</head>
<body>

    <button class="no-print-btn no-print" onclick="window.print()">Download / Print PDF</button>

    <div class="page">
        <div class="border-gold">
            <div class="inner-border">
                <p style="text-transform: uppercase; letter-spacing: 5px; color: #d4af37; font-weight: bold;">Official Certificate</p>
                <h1 class="title">Certificate of Achievement</h1>
                <p class="subtitle">This is to proudly certify that</p>
                <div class="name"><?php echo $full_name; ?></div>
                <p class="body-text">
                    Has successfully fulfilled the requirements as a Peer Mentor, completing all mandatory tutoring sessions with distinction on the TutorBuddy platform.
                </p>

                <div class="footer">
                    <div style="text-align: left;">
                        <div class="signature">Program Coordinator</div>
                        <p style="font-size: 10pt; margin: 5pt 0;">Issued on: <?php echo date('d/m/Y'); ?></p>
                    </div>
                    <div class="cert-id">
                        Verification ID: <?php echo $code; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

</body>
</html>