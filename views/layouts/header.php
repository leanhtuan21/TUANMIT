<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title ?? APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo APP_URL; ?>/assets/css/style.css">
    
    <?php if (isset($extra_css)) { ?>
        <?php echo $extra_css; ?>
    <?php } ?>

    <!-- Global page slider removed (use page-local sliders) -->
</head>
<body>
    <?php 
    $flash = getFlash();
    if ($flash) { 
    ?>
    <div class="position-fixed top-0 end-0 p-3" style="z-index: 11000">
        <div class="toast show" role="alert">
            <div class="toast-header bg-<?php echo $flash['type']; ?> text-white">
                <strong class="me-auto">
                    <i class="fas fa-<?php echo $flash['type'] == 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                    Thông báo
                </strong>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>
            </div>
            <div class="toast-body">
                <?php echo htmlspecialchars($flash['message']); ?>
            </div>
        </div>
    </div>
    <?php } ?>
