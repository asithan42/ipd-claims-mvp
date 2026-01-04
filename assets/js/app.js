// assets/js/app.js - Main JavaScript file

document.addEventListener('DOMContentLoaded', function() {
    // Initialize tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Initialize popovers
    var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    var popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });
    
    // Auto-dismiss alerts after 5 seconds
    setTimeout(function() {
        var alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
        alerts.forEach(function(alert) {
            var bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
    
    // Form validation enhancement
    var forms = document.querySelectorAll('.needs-validation');
    Array.prototype.slice.call(forms).forEach(function(form) {
        form.addEventListener('submit', function(event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    });
    
    // File input preview
    document.querySelectorAll('.file-input-preview').forEach(function(input) {
        input.addEventListener('change', function(e) {
            var fileName = e.target.files[0]?.name || 'No file chosen';
            var label = input.nextElementSibling;
            if (label && label.classList.contains('file-input-label')) {
                label.textContent = fileName;
            }
        });
    });
    
    // Date pickers
    document.querySelectorAll('.datepicker').forEach(function(input) {
        input.type = 'date';
    });
    
    // Auto-calculate age from date of birth
    var dobInputs = document.querySelectorAll('input[name="date_of_birth"]');
    dobInputs.forEach(function(input) {
        input.addEventListener('change', function() {
            var dob = new Date(this.value);
            var today = new Date();
            var age = today.getFullYear() - dob.getFullYear();
            var m = today.getMonth() - dob.getMonth();
            if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) {
                age--;
            }
            
            // Find age field and update
            var ageField = this.closest('form').querySelector('input[name="age"]');
            if (ageField) {
                ageField.value = age;
            }
        });
    });
    
    // Claim amount calculation
    var billAmountInputs = document.querySelectorAll('input[name="total_bill_amount"]');
    billAmountInputs.forEach(function(input) {
        input.addEventListener('input', function() {
            var form = this.closest('form');
            var coverageLimit = form.querySelector('input[name="coverage_limit"]')?.value || 0;
            var billAmount = parseFloat(this.value) || 0;
            
            // Calculate shortfall
            var shortfall = Math.max(0, billAmount - coverageLimit);
            var shortfallField = form.querySelector('input[name="patient_payable"]');
            if (shortfallField) {
                shortfallField.value = shortfall.toFixed(2);
            }
            
            // Calculate approved amount (min of bill amount and coverage)
            var approvedAmount = Math.min(billAmount, coverageLimit);
            var approvedField = form.querySelector('input[name="approved_amount"]');
            if (approvedField) {
                approvedField.value = approvedAmount.toFixed(2);
            }
        });
    });
    
    // Search functionality
    var searchInputs = document.querySelectorAll('.table-search');
    searchInputs.forEach(function(input) {
        input.addEventListener('keyup', function() {
            var filter = this.value.toLowerCase();
            var table = this.closest('.table-responsive').querySelector('table');
            var rows = table.querySelectorAll('tbody tr');
            
            rows.forEach(function(row) {
                var text = row.textContent.toLowerCase();
                row.style.display = text.indexOf(filter) > -1 ? '' : 'none';
            });
        });
    });
    
    // Export buttons
    document.querySelectorAll('.export-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            var format = this.dataset.format || 'csv';
            var tableId = this.dataset.table;
            
            if (tableId) {
                exportTable(tableId, format);
            }
        });
    });
    
    // Auto-refresh for dashboard
    if (window.location.pathname.includes('dashboard.php')) {
        setInterval(function() {
            fetch('includes/ajax.php?action=dashboard_stats')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Update stats cards
                        document.querySelectorAll('.stat-card').forEach(card => {
                            var stat = card.dataset.stat;
                            if (data[stat]) {
                                card.querySelector('.stat-value').textContent = data[stat];
                            }
                        });
                    }
                });
        }, 30000); // Refresh every 30 seconds
    }
});

// Export table to CSV/Excel
function exportTable(tableId, format) {
    var table = document.getElementById(tableId);
    if (!table) return;
    
    var rows = table.querySelectorAll('tr');
    var data = [];
    
    rows.forEach(function(row) {
        var rowData = [];
        row.querySelectorAll('th, td').forEach(function(cell) {
            // Skip action columns
            if (!cell.closest('td.actions')) {
                rowData.push(cell.textContent.trim());
            }
        });
        data.push(rowData);
    });
    
    if (format === 'csv') {
        exportToCSV(data, 'export.csv');
    } else if (format === 'excel') {
        exportToExcel(data, 'export.xlsx');
    }
}

function exportToCSV(data, filename) {
    var csvContent = data.map(row => row.map(cell => `"${cell}"`).join(',')).join('\n');
    var blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    saveAs(blob, filename);
}

function exportToExcel(data, filename) {
    // Simple Excel export using CSV with .xlsx extension
    var csvContent = data.map(row => row.map(cell => `"${cell}"`).join(',')).join('\n');
    var blob = new Blob([csvContent], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    saveAs(blob, filename);
}

// Save file utility
function saveAs(blob, filename) {
    var link = document.createElement('a');
    if (link.download !== undefined) {
        var url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', filename);
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
}

// Confirm before action
function confirmAction(message, callback) {
    if (confirm(message || 'Are you sure?')) {
        callback();
    }
}

// Show loading spinner
function showLoading() {
    var spinner = document.createElement('div');
    spinner.className = 'spinner-container';
    spinner.innerHTML = '<div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>';
    document.body.appendChild(spinner);
}

// Hide loading spinner
function hideLoading() {
    var spinner = document.querySelector('.spinner-container');
    if (spinner) {
        spinner.remove();
    }
}

// AJAX helper
function ajaxRequest(url, data, method = 'POST') {
    showLoading();
    
    return fetch(url, {
        method: method,
        headers: {
            'Content-Type': 'application/json',
        },
        body: method === 'POST' ? JSON.stringify(data) : null
    })
    .then(response => response.json())
    .finally(hideLoading);
}