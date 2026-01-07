<?php
/**
 * Download CSV Template
 * Tạo và download file CSV mẫu
 */

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="import_questions_template.csv"');

// Create output stream
$output = fopen('php://output', 'w');

// Add BOM for UTF-8 (để Excel hiển thị đúng tiếng Việt)
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Header row
$header = [
    'question_type',
    'question_text',
    'points',
    'difficulty',
    'answer1',
    'answer2',
    'answer3',
    'answer4',
    'correct_answers',
    'explanation'
];
fputcsv($output, $header);

// Example rows
$examples = [
    // Radio example
    [
        'radio',
        'Thủ đô của Việt Nam là gì?',
        '1',
        'easy',
        'Hà Nội',
        'TP. Hồ Chí Minh',
        'Đà Nẵng',
        'Huế',
        '1',
        'Hà Nội là thủ đô của Việt Nam từ năm 1010'
    ],
    
    // Checkbox example
    [
        'checkbox',
        'Chọn các ngôn ngữ lập trình hướng đối tượng:',
        '2',
        'medium',
        'Java',
        'Python',
        'HTML',
        'C++',
        '1,2,4',
        'Java, Python và C++ đều là ngôn ngữ hướng đối tượng'
    ],
    
    // Input example
    [
        'input',
        'Năm Việt Nam thống nhất là?',
        '1',
        'easy',
        '1975',
        'năm 1975',
        '30/4/1975',
        '',
        '',
        'Việt Nam thống nhất ngày 30/4/1975'
    ],
    
    // Matching example
    [
        'matching',
        'Nối tên thủ đô với quốc gia:',
        '3',
        'medium',
        'Paris|France',
        'London|England',
        'Tokyo|Japan',
        'Berlin|Germany',
        '',
        'Ghép đúng các cặp thủ đô - quốc gia'
    ],
    
    // Essay example
    [
        'essay',
        'Trình bày vai trò của giáo dục trong xã hội hiện đại (tối thiểu 200 từ)',
        '5',
        'hard',
        '',
        '',
        '',
        '',
        '',
        'Đánh giá dựa trên: Nội dung, logic, diễn đạt'
    ]
];

foreach ($examples as $example) {
    fputcsv($output, $example);
}

fclose($output);
exit;
