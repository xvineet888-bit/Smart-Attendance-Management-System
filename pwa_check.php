<?php
$files = ['manifest.json', 'service-worker.js', 'login.php'];
echo "<h1>PWA Diagnostic Tool</h1>";

foreach ($files as $file) {
    if (file_exists($file)) {
        echo "<div style='color:green'>✅ Found: <b>$file</b></div>";
    } else {
        echo "<div style='color:red'>❌ MISSING: <b>$file</b> (Make sure it is in this folder!)</div>";
    }
}

echo "<hr>";
echo "<h3>Next Steps:</h3>";
echo "1. If any file is missing, create it.<br>";
echo "2. If all are green, open <b>login.php</b>.<br>";
echo "3. Press <b>F12</b> on your keyboard -> Go to <b>Application</b> tab -> Click <b>Manifest</b> on the left.<br>";
echo "4. Look for any Red Errors there.";
?>