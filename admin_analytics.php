<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') { header("Location: login.php"); exit(); }

// 1. BASIC COUNTS
$total_students = $conn->query("SELECT COUNT(*) FROM users WHERE role='student'")->fetch_row()[0];
$total_teachers = $conn->query("SELECT COUNT(*) FROM users WHERE role='teacher'")->fetch_row()[0];

// 2. SECTION-WISE PERFORMANCE
$section_data = [];
$best_section = ['name' => 'N/A', 'score' => 0];
$worst_section = ['name' => 'N/A', 'score' => 100];

// Get all unique branches
$branches = $conn->query("SELECT DISTINCT branch FROM users WHERE role='student' AND branch IS NOT NULL");

while($b = $branches->fetch_assoc()) {
    $branch_name = $b['branch'];
    $branch_sql = $conn->real_escape_string($branch_name);
    
    // Calculate stats for this branch
    $sql = "SELECT 
                COUNT(*) as total, 
                SUM(CASE WHEN status='Present' THEN 1 ELSE 0 END) as present 
            FROM attendance a 
            JOIN users u ON a.student_id = u.id 
            WHERE u.branch = '$branch_sql'";
            
    $stats = $conn->query($sql)->fetch_assoc();
    $total = $stats['total'];
    $present = $stats['present'];
    
    $percent = $total > 0 ? round(($present / $total) * 100) : 0;
    
    // Store for Chart
    $section_data[] = ['name' => $branch_name, 'percent' => $percent];
    
    // Update Best/Worst (only if data exists)
    if ($total > 0) {
        if ($percent > $best_section['score']) {
            $best_section = ['name' => $branch_name, 'score' => $percent];
        }
        if ($percent < $worst_section['score']) {
            $worst_section = ['name' => $branch_name, 'score' => $percent];
        }
    }
}

// Prepare Data for JS Chart
$labels = json_encode(array_column($section_data, 'name'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$data_points = json_encode(array_column($section_data, 'percent'));
?>

<!DOCTYPE html>
<html>
<head>
    <title>Admin Analytics</title>
    <!-- Chart.js Library -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f7fafc; padding: 40px; }
        .container { max-width: 1100px; margin: auto; }
        
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        h1 { color: #2d3748; margin: 0; }
        
        .btn-back { text-decoration: none; color: #4a5568; font-weight: bold; background: white; padding: 10px 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .btn-back:hover { background: #edf2f7; }

        /* Stats Grid */
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 30px; }
        .card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); text-align: center; }
        .card h3 { margin: 0; font-size: 36px; color: #2b6cb0; }
        .card p { margin: 5px 0 0; color: #718096; font-size: 14px; font-weight: bold; text-transform: uppercase; }
        
        .card.green h3 { color: #38a169; }
        .card.red h3 { color: #e53e3e; }
        
        /* Chart Section */
        .chart-container { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); height: 400px; }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <div class="container">
        <div class="header">
            <h1>📊 College Analytics</h1>
            <a href="admin_dashboard.php" class="btn-back">← Back to Management</a>
        </div>

        <!-- 4 Key Stats -->
        <div class="stats-grid">
            <div class="card">
                <h3><?php echo h($total_students); ?></h3>
                <p>Total Students</p>
            </div>
            <div class="card">
                <h3><?php echo h($total_teachers); ?></h3>
                <p>Total Teachers</p>
            </div>
            <div class="card green">
                <h3><?php echo h($best_section['name']); ?></h3>
                <p>Best Attendance (<?php echo h($best_section['score']); ?>%)</p>
            </div>
            <div class="card red">
                <h3><?php echo h($worst_section['name']); ?></h3>
                <p>Needs Improvement (<?php echo h($worst_section['score']); ?>%)</p>
            </div>
        </div>

        <!-- Bar Chart -->
        <div class="chart-container">
            <canvas id="sectionChart"></canvas>
        </div>
    </div>

    <script>
        const ctx = document.getElementById('sectionChart').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?php echo $labels; ?>,
                datasets: [{
                    label: 'Attendance Percentage',
                    data: <?php echo $data_points; ?>,
                    backgroundColor: [
                        'rgba(66, 153, 225, 0.6)',
                        'rgba(72, 187, 120, 0.6)',
                        'rgba(237, 137, 54, 0.6)',
                        'rgba(245, 101, 101, 0.6)',
                        'rgba(159, 122, 234, 0.6)'
                    ],
                    borderColor: [
                        'rgba(66, 153, 225, 1)',
                        'rgba(72, 187, 120, 1)',
                        'rgba(237, 137, 54, 1)',
                        'rgba(245, 101, 101, 1)',
                        'rgba(159, 122, 234, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100,
                        title: { display: true, text: 'Percentage (%)' }
                    }
                },
                plugins: {
                    legend: { display: false },
                    title: { display: true, text: 'Average Attendance by Section', font: { size: 18 } }
                }
            }
        });
    </script>
</body>
</html>