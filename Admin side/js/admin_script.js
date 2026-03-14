// admin_script.js - Common admin JavaScript functions

// Debug panel toggle
function toggleDebug() {
    const panel = document.getElementById('debugPanel');
    if (panel) {
        panel.style.display = panel.style.display === 'block' ? 'none' : 'block';
        if (panel.style.display === 'block') {
            updateDebugInfo();
        }
    }
}

// Update debug info
function updateDebugInfo() {
    const panel = document.getElementById('debugPanel');
    if (!panel) return;
    
    const form = document.getElementById('productForm');
    let debugInfo = '';
    
    if (form) {
        debugInfo += '=== FORM DATA ===\n';
        const inputs = form.querySelectorAll('input, textarea, select');
        inputs.forEach(input => {
            debugInfo += `${input.name}: ${input.value}\n`;
        });
    }
    
    debugInfo += '\n=== PAGE INFO ===\n';
    debugInfo += `URL: ${window.location.href}\n`;
    debugInfo += `Timestamp: ${new Date().toLocaleString()}\n`;
    
    panel.innerHTML = '<pre>' + debugInfo + '</pre>';
}

// Form validation helper
function validateForm() {
    const name = document.getElementById('productName')?.value.trim();
    const price = document.getElementById('productPrice')?.value;
    const stock = document.getElementById('productStock')?.value;
    const submitBtn = document.getElementById('submitBtn');
    
    if (!name) {
        alert('❌ Product name is required.');
        document.getElementById('productName')?.focus();
        return false;
    }
    
    if (!price || parseFloat(price) < 0) {
        alert('❌ Please enter a valid price (0 or higher).');
        document.getElementById('productPrice')?.focus();
        return false;
    }
    
    if (!stock || parseInt(stock) < 0) {
        alert('❌ Please enter a valid stock quantity (0 or higher).');
        document.getElementById('productStock')?.focus();
        return false;
    }
    
    // Show loading state
    if (submitBtn) {
        submitBtn.innerHTML = '⏳ Processing...';
        submitBtn.disabled = true;
        
        // Re-enable button after 10 seconds just in case
        setTimeout(() => {
            if (submitBtn.disabled) {
                submitBtn.innerHTML = submitBtn.getAttribute('data-original-text') || 'Submit';
                submitBtn.disabled = false;
                alert('⚠️ Form submission is taking longer than expected. Please check your connection.');
            }
        }, 10000);
    }
    
    return true;
}

// File size validation
function validateFileSize(input, maxSizeMB, message) {
    if (input.files.length > 0) {
        const maxSize = maxSizeMB * 1024 * 1024;
        for (let file of input.files) {
            if (file.size > maxSize) {
                alert(`❌ "${file.name}" is too large (${(file.size/1024/1024).toFixed(1)}MB). ${message}`);
                input.value = '';
                return false;
            }
        }
    }
    return true;
}

// Auto-dismiss alerts
function autoDismissAlerts() {
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            setTimeout(() => bsAlert.close(), 5000);
        });
    }, 3000);
}

// Initialize tooltips
function initTooltips() {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
}

// Confirm before delete
function confirmDelete(message = 'Are you sure you want to delete this item?') {
    return confirm(message);
}

// Format currency
function formatCurrency(amount) {
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD'
    }).format(amount);
}

// Update form values display
function updateFormValues() {
    const valuesDiv = document.getElementById('formValues');
    if (!valuesDiv) return;
    
    const name = document.getElementById('productName')?.value || '';
    const price = document.getElementById('productPrice')?.value || '';
    const discount = document.getElementById('productDiscount')?.value || '';
    const stock = document.getElementById('productStock')?.value || '';
    
    valuesDiv.innerHTML = `
        Name: ${name.substring(0, 20)}${name.length > 20 ? '...' : ''}<br>
        Price: $${price}<br>
        Discount: $${discount}<br>
        Stock: ${stock}
    `;
}

// Document ready function
document.addEventListener('DOMContentLoaded', function() {
    // Auto-dismiss alerts
    autoDismissAlerts();
    
    // Initialize tooltips
    initTooltips();
    
    // File size validation for image uploads
    const imageInput = document.getElementById('productImages');
    if (imageInput) {
        imageInput.addEventListener('change', function() {
            validateFileSize(this, 5, 'Max 5MB per image.');
        });
    }
    
    // File size validation for video uploads
    const videoInput = document.getElementById('productVideo');
    if (videoInput) {
        videoInput.addEventListener('change', function() {
            validateFileSize(this, 50, 'Max 50MB.');
        });
    }
    
    // Monitor form changes for real-time updates
    const form = document.getElementById('productForm');
    if (form) {
        const inputs = form.querySelectorAll('input, textarea, select');
        inputs.forEach(input => {
            input.addEventListener('change', updateFormValues);
            input.addEventListener('keyup', updateFormValues);
        });
        
        // Initial update
        updateFormValues();
        
        // Save original button text
        const submitBtn = document.getElementById('submitBtn');
        if (submitBtn && !submitBtn.getAttribute('data-original-text')) {
            submitBtn.setAttribute('data-original-text', submitBtn.innerHTML);
        }
    }
    
    // Add confirmation to all delete buttons
    const deleteButtons = document.querySelectorAll('form button[name="delete_product"], form button[name="delete_image"]');
    deleteButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            if (!confirmDelete('Are you sure you want to delete this? This action cannot be undone.')) {
                e.preventDefault();
            }
        });
    });
    
    // Log form submission
    if (form) {
        form.addEventListener('submit', function() {
            console.log('Form submitted at: ' + new Date().toLocaleString());
        });
    }
});

// Export functions for use in other scripts
window.adminUtils = {
    toggleDebug,
    validateForm,
    validateFileSize,
    confirmDelete,
    formatCurrency,
    updateFormValues
};