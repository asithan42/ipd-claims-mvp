<?php
// includes/footer.php - Common footer template
?>
        </main>
        
        <footer class="mt-5 py-3 border-top">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-md-6">
                        <span class="text-muted">© <?php echo date('Y'); ?> TPA Claims Management System v<?php echo APP_VERSION; ?></span>
                    </div>
                    <div class="col-md-6 text-end">
                        <span class="text-muted">
                            <i class="fas fa-user-circle me-1"></i>
                            <?php 
                            $user = getCurrentUser();
                            if ($user) {
                                echo htmlspecialchars($user['full_name']) . ' (' . ROLES[$user['role']] . ')';
                            }
                            ?>
                        </span>
                    </div>
                </div>
            </div>
        </footer>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Custom JS -->
    <script src="<?php echo BASE_URL; ?>assets/js/app.js"></script>
</body>
</html>