function openPreOrderModal(id, name, price, imagePath) {
    // Show pre-order animation first with product details
    showPreOrderAnimation(name, price, imagePath);

    // Set product details
    document.getElementById('preOrderProductId').value = id;
    document.getElementById('preOrderProductName').textContent = name;
    document.getElementById('preOrderProductPrice').textContent = `Tsh ${price.toLocaleString()}`;
    document.getElementById('preOrderProductImage').src = imagePath;
    document.getElementById('summary-product').textContent = name;

    currentProductPrice = price;

    // Calculate and display payment amounts
    document.getElementById('full-amount').textContent = `Tsh ${price.toLocaleString()}`;
    document.getElementById('half-amount').textContent = `Tsh ${(price * 0.5).toLocaleString()}`;

    // Reset form
    document.getElementById('customer_name').value = '';
    document.getElementById('customer_phone').value = '';
    document.getElementById('customer_location').value = '';

    // Reset payment options
    document.querySelectorAll('.payment-option').forEach(option => {
        option.classList.remove('selected');
    });
    document.querySelectorAll('input[name="payment_option"]').forEach(input => {
        input.checked = false;
    });

    // Reset summary
    document.getElementById('summary-amount').textContent = 'Please select payment option';

    // Open modal after animation
    setTimeout(() => {
        document.getElementById('preOrderModal').style.display = 'block';
    }, 500);
}

function showPreOrderAnimation(productName, productPrice, imagePath) {
    const animation = document.getElementById('preOrderAnimation');
    animation.classList.add('show');

    // Show popup message
    setTimeout(() => {
        showPreOrderPopup(productName, productPrice);
    }, 250);

    // Flash effect
    const flash = document.getElementById('flashEffect');
    flash.classList.add('show');
    setTimeout(() => {
        flash.classList.remove('show');
    }, 300);

    // Hide animation after 0.5 seconds
    setTimeout(() => {
        animation.classList.remove('show');
    }, 500);
}

function showPreOrderPopup(productName, productPrice) {
    // Create popup element
    const popup = document.createElement('div');
    popup.id = 'preOrderPopup';
    popup.style.position = 'fixed';
    popup.style.top = '50%';
    popup.style.left = '50%';
    popup.style.transform = 'translate(-50%, -50%)';
    popup.style.backgroundColor = '#25D366';
    popup.style.color = 'white';
    popup.style.padding = '20px';
    popup.style.borderRadius = '10px';
    popup.style.boxShadow = '0 10px 30px rgba(0, 0, 0, 0.3)';
    popup.style.zIndex = '3000';
    popup.style.maxWidth = '300px';
    popup.style.textAlign = 'center';
    popup.style.fontFamily = 'Montserrat, sans-serif';
    popup.innerHTML = `
        <i class="fab fa-whatsapp" style="font-size: 2rem; margin-bottom: 10px;"></i>
        <h3 style="margin-bottom: 10px; font-size: 1.2rem;">Pre-Order Photo Taken!</h3>
        <p style="margin-bottom: 15px; font-size: 0.9rem;">${productName}<br>Tsh ${productPrice.toLocaleString()}</p>
        <p style="font-size: 0.8rem; margin-bottom: 15px;">Contact us for payment details</p>
        <button onclick="closePreOrderPopup()" style="background: white; color: #25D366; border: none; padding: 8px 16px; border-radius: 5px; cursor: pointer; font-weight: 600;">OK</button>
    `;

    document.body.appendChild(popup);

    // Auto close after 3 seconds
    setTimeout(() => {
        closePreOrderPopup();
    }, 3000);
}

function closePreOrderPopup() {
    const popup = document.getElementById('preOrderPopup');
    if (popup) {
        popup.remove();
    }
}

function closePreOrderModal() {
    document.getElementById('preOrderModal').style.display = 'none';
}

function selectPaymentOption(value, element) {
    // Update UI
    document.querySelectorAll('.payment-option').forEach(option => {
        option.classList.remove('selected');
    });
    element.classList.add('selected');

    // Update the radio button
    document.querySelector(`input[value="${value}"]`).checked = true;

    // Update summary
    const amount = value === 'full' ? currentProductPrice : currentProductPrice * 0.5;
    document.getElementById('summary-amount').textContent = `Tsh ${amount.toLocaleString()}`;
}

// Add event listener to pre-order form submission to handle backend integration and WhatsApp redirect
document.addEventListener('DOMContentLoaded', () => {
    const preOrderForm = document.querySelector('.pre-order-form');
    if (preOrderForm) {
        preOrderForm.addEventListener('submit', (e) => {
            // Let the form submit normally to backend PHP for processing and WhatsApp redirect
            // Optionally, you can add client-side validation or loading state here
        });
    }
});

// Buy now function
function buyNow(id, name, price, image) {
    addToCart(id, name, price, image);
    openCart();
}

// Mobile menu functionality
function openMobileMenu() {
    document.getElementById('mobileMenu').classList.add('open');
}

function closeMobileMenu() {
    document.getElementById('mobileMenu').classList.remove('open');
}

// Notification function
function showNotification(message) {
    // Create notification element
    const notification = document.createElement('div');
    notification.style.position = 'fixed';
    notification.style.bottom = '20px';
    notification.style.right = '20px';
    notification.style.backgroundColor = '#28a745';
    notification.style.color = 'white';
    notification.style.padding = '12px 20px';
    notification.style.borderRadius = '6px';
    notification.style.boxShadow = '0 4px 12px rgba(0, 0, 0, 0.1)';
    notification.style.zIndex = '1000';
    notification.style.opacity = '0';
    notification.style.transform = 'translateY(20px)';
    notification.style.transition = 'all 0.3s ease';
    notification.textContent = message;

    document.body.appendChild(notification);

    // Animate in
    setTimeout(() => {
        notification.style.opacity = '1';
        notification.style.transform = 'translateY(0)';
    }, 10);

    // Remove after 3 seconds
    setTimeout(() => {
        notification.style.opacity = '0';
        notification.style.transform = 'translateY(20px)';
        setTimeout(() => {
            document.body.removeChild(notification);
        }, 300);
    }, 3000);
}

// Close modals when clicking outside
window.onclick = function(event) {
    const cartModal = document.getElementById('cartModal');
    if (event.target === cartModal) {
        closeCart();
    }

    const preOrderModal = document.getElementById('preOrderModal');
    if (event.target === preOrderModal) {
        closePreOrderModal();
    }
}
