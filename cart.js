/* JMK FR FOODHOUSE - server-side authenticated cart */
(function () {
    if (window.Cart) return;

    var csrfToken = '';
    var isLoggedIn = false; // tracked after auth check

    // Get CSRF token from the page
    function fetchCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) {
            csrfToken = meta.content;
            return;
        }
        var forms = document.getElementsByTagName('form');
        for (var i = 0; i < forms.length; i++) {
            var hidden = forms[i].querySelector('input[name="csrf"]');
            if (hidden && hidden.value) {
                csrfToken = hidden.value;
                return;
            }
        }
    }

    // Check authentication status by calling server
    function checkAuthStatus() {
        if (!csrfToken) return Promise.resolve(false);
        return fetch('ajax/cart_handler.php', {
            method: 'POST',
            headers: {
                'X-CSRF-Token': csrfToken,
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: 'action=get'
        }).then(function (resp) {
            if (resp.status === 401) {
                isLoggedIn = false;
                return false;
            }
            if (!resp.ok) throw new Error('network');
            return resp.json();
        }).then(function (data) {
            if (data && data.ok && data.items !== undefined) {
                isLoggedIn = true;
                return true;
            }
            isLoggedIn = false;
            return false;
        });
    }

    fetchCsrfToken();

    // Show login-required modal/dialog
    function showLoginRequired(productInfo) {
        // Remove any existing login modal
        var existing = document.querySelector('.jmk-login-modal');
        if (existing) existing.remove();

        var modal = document.createElement('div');
        modal.className = 'jmk-login-modal';
        modal.innerHTML = '<div class="jmk-login-content">' +
            '<p>Please log in to your account before adding items to your cart.</p>' +
            '<div class="jmk-login-actions">' +
            '<button class="btn jmk-login-btn">Login</button>' +
            '<button class="btn jmk-continue-btn">Continue Shopping</button>' +
            '</div>' +
            '</div>';

        // Position modal
        modal.style.position = 'fixed';
        modal.style.top = '0';
        modal.style.left = '0';
        modal.style.width = '100%';
        modal.style.height = '100%';
        modal.style.background = 'rgba(0,0,0,0.5)';
        modal.style.zIndex = '9999';
        modal.style.display = 'flex';
        modal.style.alignItems = 'center';
        modal.style.justifyContent = 'center';

        // Content styling
        var content = modal.querySelector('.jmk-login-content');
        content.style.background = 'var(--surface)';
        content.style.borderRadius = '15px';
        content.style.padding = '40px 30px';
        content.style.maxWidth = '400px';
        content.style.width = '100%';
        textAlign = 'center';

        var p = content.querySelector('p');
        p.style.fontSize = '16px';
        p.style.marginBottom = '24px';
        p.style.color = 'var(--light)';

        var actions = content.querySelector('.jmk-login-actions');
        actions.style.display = 'flex';
        actions.style.justifyContent = 'center';
        actions.style.gap = '20px';
        actions.style.marginTop = '24px';

        var loginBtn = content.querySelector('.jmk-login-btn');
        loginBtn.style.background = 'var(--accent)';
        loginBtn.style.color = 'var(--primary)';
        loginBtn.style.padding = '10px 24px';
        loginBtn.style.border = 'none';
        loginBtn.style.borderRadius = '30px';
        loginBtn.style.fontFamily = 'inherit';
        loginBtn.fontSize = '15px';
        loginBtn.fontWeight = '600';
        loginBtn.cursor = 'pointer';

        var continueBtn = content.querySelector('.jmk-continue-btn');
        continueBtn.style.background = 'transparent';
        continueBtn.style.color = 'var(--accent)';
        continueBtn.style.border = '2px solid var(--accent)';
        continueBtn.style.padding = '10px 24px';
        continueBtn.style.borderRadius = '30px';
        continueBtn.style.fontFamily = 'inherit';
        continueBtn.fontSize = '15px';
        continueBtn.cursor = 'pointer';

        // Login action - redirect to login page with product info in URL state
        loginBtn.onclick = function () {
            // Preserve the product info by storing it in a data attribute
            // that the login page can read, or pass via next parameter
            window.location.href = 'login.php?add_product=' + encodeURIComponent(
                JSON.stringify(productInfo)
            );
        };

        // Continue shopping - just close modal
        continueBtn.onclick = function () {
            modal.remove();
        };

        document.body.appendChild(modal);
    }

    // AJAX wrapper for cart operations
    function cartAjax(action, data) {
        var body = 'action=' + action;
        if (data) {
            Object.keys(data).forEach(function (key) {
                body += '&' + key + '=' + encodeURIComponent(data[key]);
            });
        }

        return fetch('ajax/cart_handler.php', {
            method: 'POST',
            headers: {
                'X-CSRF-Token': csrfToken,
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body
        }).then(function (resp) {
            // Handle 401 - unauthenticated
            if (resp.status === 401) {
                return resp.json().then(function (json) {
                    // Show login required if product info available
                    if (productInfo && !isLoggedIn) {
                        showLoginRequired(productInfo);
                    }
                    return { status: 'unauth', data: json };
                });
            }
            if (!resp.ok) throw new Error('network');
            return resp.json();
        });
    }

    function addToCart(item) {
        // For authenticated users, call server endpoint
        // For guests, show login required immediately
        if (!isLoggedIn) {
            showLoginRequired(item);
            return Promise.reject(new Error('guest'));
        }

        return cartAjax('add', {
            product_id: item.id,
            qty: item.qty || 1
        }).then(function (result) {
            if (result.status === 'unauth') return;

            if (result && result.ok) {
                // Update localStorage copy for immediate UI feedback & compatibility
                var cart = JSON.parse(localStorage.getItem(KEY) || '[]');
                var found = cart.find(function (p) { return p.id === item.id; });
                if (found) { found.qty = Math.min(found.qty + (result.qty_added || 1), 50); }
                else { cart.push({ id: item.id, name: item.name, price: item.price, image: item.image, qty: result.qty_added || 1 }); }
                localStorage.setItem(KEY, JSON.stringify(cart));

                // Show success notification (existing behavior)
                var toast = document.getElementById('toast');
                if (toast) {
                    toast.textContent = item.name + ' added to cart!';
                    toast.classList.add('show');
                    clearTimeout(window.toastTimer);
                    window.toastTimer = setTimeout(function () { toast.classList.remove('show'); }, 1800);
                }
            }
        });
    }

    function changeQty(id, delta) {
        if (!isLoggedIn) {
            // Guest - block the operation
            showLoginRequired();
            return Promise.reject(new Error('guest'));
        }

        return cartAjax('update_qty', {
            product_id: id,
            qty: delta
        }).then(function (result) {
            if (result.status === 'unauth') return;

            if (result && result.ok) {
                // Update localStorage copy
                var cart = JSON.parse(localStorage.getItem(KEY) || '[]');
                var item = cart.find(function (p) { return p.id === id; });
                if (!item) return;

                if (result.action === 'removed') {
                    cart = cart.filter(function (p) { return p.id !== id; });
                } else {
                    item.qty = Math.max(1, item.qty + delta);
                    if (item.qty <= 0) cart = cart.filter(function (p) { return p.id !== id; });
                }
                localStorage.setItem(KEY, JSON.stringify(cart));
            }
        });
    }

    function removeItem(id) {
        if (!isLoggedIn) {
            // Guest - block the operation
            showLoginRequired();
            return Promise.reject(new Error('guest'));
        }

        return cartAjax('remove', {
            product_id: id
        }).then(function (result) {
            if (result.status === 'unauth') return;

            if (result && result.ok) {
                // Update localStorage copy
                var cart = JSON.parse(localStorage.getItem(KEY) || '[]');
                cart = cart.filter(function (p) { return p.id !== id; });
                localStorage.setItem(KEY, JSON.stringify(cart));
            }
        });
    }

    function clearCart() {
        if (!isLoggedIn) {
            showLoginRequired();
            return Promise.reject(new Error('guest'));
        }

        return cartAjax('clear', {}).then(function (result) {
            if (result && result.ok) {
                localStorage.setItem(KEY, JSON.stringify([]));
            }
        });
    }

    function getCartSync() {
        try { return JSON.parse(localStorage.getItem(KEY) || '[]'); }
        catch (e) { return []; }
    }

    function formatPeso(n) {
        return '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function updateBadge() {
        // Get cart from server for accurate count if logged in
        if (isLoggedIn && csrfToken) {
            cartAjax('get', {}).then(function (data) {
                if (data && data.ok && data.cart_count !== undefined) {
                    var n = data.cart_count;
                    var link = document.querySelector('nav a[href="cart.php"]');
                    if (!link) return;
                    var badge = link.querySelector('.cart-badge');
                    if (!badge) {
                        badge = document.createElement('span');
                        badge.className = 'cart-badge';
                        link.appendChild(badge);
                    }
                    badge.textContent = n;
                    badge.style.display = n > 0 ? 'inline-block' : 'none';
                }
            });
        } else {
            // Fall back to localStorage
            try {
                var cart = JSON.parse(localStorage.getItem(KEY) || '[]');
                var n = cart.reduce(function (total, p) { return total + (p.qty || 0); }, 0);
                var link = document.querySelector('nav a[href="cart.php"]');
                if (!link) return;
                var badge = link.querySelector('.cart-badge');
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'cart-badge';
                    link.appendChild(badge);
                }
                badge.textContent = n;
                badge.style.display = n > 0 ? 'inline-block' : 'none';
            } catch (e) {}
        }
    }

    // Initialize auth check on page load
    document.addEventListener('DOMContentLoaded', function () {
        if (csrfToken) {
            checkAuthStatus().then(function (loggedIn) {
                isLoggedIn = loggedIn;
                updateBadge();
            });
        } else {
            isLoggedIn = false;
            updateBadge();
        }
    });

    window.Cart = {
        get: function() { return getCartSync(); },
        add: addToCart,
        changeQty: changeQty,
        remove: removeItem,
        clear: clearCart,
        count: function() {
            if (isLoggedIn && csrfToken) {
                return cartAjax('get', {}).then(function(data) {
                    if (data && data.ok) return data.cart_count;
                    return 0;
                });
            }
            try {
                var cart = JSON.parse(localStorage.getItem(KEY) || '[]');
                return cart.reduce(function(n, p) { return n + (p.qty || 0); }, 0);
            } catch (e) { return 0; }
        },
        formatPeso: formatPeso,
        updateBadge: updateBadge,
        _isLoggedIn: function() { return isLoggedIn; },
        _csrfToken: function() { return csrfToken; }
    };

    // Expose login required function globally if needed
    window.jmkShowLoginRequired = showLoginRequired;
})();