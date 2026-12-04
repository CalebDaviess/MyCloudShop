const menuButton = document.querySelector('.mobile-menu-toggle');
const navigation = document.querySelector('#primary-navigation, .store-nav, .header-actions');

if (menuButton && navigation) {
    const closeMenu = () => {
        menuButton.setAttribute('aria-expanded', 'false');
        navigation.classList.remove('is-open');
    };

    menuButton.addEventListener('click', () => {
        const isOpen = menuButton.getAttribute('aria-expanded') === 'true';
        menuButton.setAttribute('aria-expanded', String(!isOpen));
        navigation.classList.toggle('is-open', !isOpen);
    });

    navigation.addEventListener('click', (event) => {
        if (event.target instanceof HTMLAnchorElement) {
            closeMenu();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMenu();
        }
    });
}

// Graceful fallback if any remote product image ever fails to load
document.addEventListener(
    'error',
    (event) => {
        const target = event.target;
        if (target instanceof HTMLImageElement && !target.dataset.fallbackApplied) {
            target.dataset.fallbackApplied = '1';
            const alt = (target.alt || '').toLowerCase();
            if (alt.includes('charg') || alt.includes('qi2')) {
                target.src = 'assets/images/hero-charger.svg';
            } else if (alt.includes('watch')) {
                target.src = 'assets/images/hero-watch.svg';
            } else if (alt.includes('camera') || alt.includes('drone')) {
                target.src = 'assets/images/hero-camera.svg';
            } else if (alt.includes('keyboard')) {
                target.src = 'assets/images/hero-keyboard.svg';
            } else if (alt.includes('speaker')) {
                target.src = 'assets/images/hero-speaker.svg';
            } else if (alt.includes('earbud')) {
                target.src = 'assets/images/hero-earbuds.svg';
            } else if (alt.includes('lamp') || alt.includes('light')) {
                target.src = 'assets/images/hero-lamp.svg';
            } else {
                target.src = 'assets/images/hero-headphones.svg';
            }
        }
    },
    true
);

// Auto-submit catalogue sort/budget/stock controls
document.querySelectorAll('.sort-select select, .stock-toggle input').forEach((control) => {
    control.addEventListener('change', () => {
        control.form?.requestSubmit();
    });
});

// Live header search with popular suggestions & smart related-product fallback
const liveSearchWrap = document.querySelector('[data-live-search]');
if (liveSearchWrap) {
    const searchInput = liveSearchWrap.querySelector('[data-search-input]');
    const categorySelect = liveSearchWrap.querySelector('[data-search-category]');
    const budgetSelect = liveSearchWrap.querySelector('[data-search-budget]');
    const dropdown = liveSearchWrap.querySelector('#header-search-dropdown');
    const defaultPane = liveSearchWrap.querySelector('[data-search-default]');
    const resultsPane = liveSearchWrap.querySelector('[data-search-results]');

    if (searchInput && dropdown && defaultPane && resultsPane) {
        let debounceTimer = null;
        let activeController = null;

        const openDropdown = () => {
            dropdown.hidden = false;
            searchInput.setAttribute('aria-expanded', 'true');
        };

        const closeDropdown = () => {
            dropdown.hidden = true;
            searchInput.setAttribute('aria-expanded', 'false');
        };

        const escapeHtml = (value) =>
            String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');

        const buildSearchUrl = (query) => {
            const params = new URLSearchParams();
            if (query) params.set('search', query);
            if (categorySelect && categorySelect.value) params.set('category', categorySelect.value);
            if (budgetSelect && budgetSelect.value) params.set('max_price', budgetSelect.value);
            const qs = params.toString();
            return `home.php${qs ? `?${qs}` : ''}#shop`;
        };

        const fetchSuggestions = async () => {
            const query = searchInput.value.trim();
            if (query.length < 2) {
                defaultPane.hidden = false;
                resultsPane.hidden = true;
                resultsPane.innerHTML = '';
                return;
            }

            if (activeController) {
                activeController.abort();
            }
            activeController = new AbortController();

            const params = new URLSearchParams({ q: query });
            if (categorySelect && categorySelect.value) params.set('category', categorySelect.value);
            if (budgetSelect && budgetSelect.value) params.set('max_price', budgetSelect.value);

            try {
                const response = await fetch(`api/search_suggest.php?${params.toString()}`, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    signal: activeController.signal,
                });
                if (!response.ok) {
                    return;
                }
                const data = await response.json();
                const items = Array.isArray(data.items) ? data.items : [];

                let html = '';
                if (data.reason) {
                    html += `<p class="search-dropdown-notice">${escapeHtml(data.reason)}</p>`;
                } else {
                    html += `<p class="search-dropdown-heading">Matching Tech (${Number(data.total || items.length)})</p>`;
                }

                html += '<div class="search-dropdown-list">';
                items.forEach((item) => {
                    const stockText = Number(item.stock) > 0 ? 'In Stock · Superb UK' : 'Out of Stock';
                    html += `
                        <a class="search-result-item" href="${escapeHtml(item.url)}" role="option">
                            <img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.name)}" loading="lazy">
                            <div>
                                <strong>${escapeHtml(item.name)}</strong>
                                <small>${escapeHtml(item.category)} · ${stockText}</small>
                            </div>
                            <span class="search-result-price">${escapeHtml(item.price)}</span>
                        </a>
                    `;
                });
                html += '</div>';

                const allUrl = buildSearchUrl(query);
                html += `
                    <div class="search-dropdown-footer">
                        <a class="search-dropdown-all" href="${escapeHtml(allUrl)}">See all ${Number(data.total || items.length)} results for “${escapeHtml(query)}” →</a>
                    </div>
                `;

                defaultPane.hidden = true;
                resultsPane.innerHTML = html;
                resultsPane.hidden = false;
                openDropdown();
            } catch (error) {
                if (error && error.name !== 'AbortError') {
                    console.error('Search suggestions unavailable.', error);
                }
            }
        };

        const scheduleFetch = () => {
            window.clearTimeout(debounceTimer);
            openDropdown();
            if (searchInput.value.trim().length < 2) {
                defaultPane.hidden = false;
                resultsPane.hidden = true;
                return;
            }
            debounceTimer = window.setTimeout(fetchSuggestions, 180);
        };

        searchInput.addEventListener('focus', () => {
            openDropdown();
            if (searchInput.value.trim().length >= 2) {
                fetchSuggestions();
            }
        });
        searchInput.addEventListener('input', scheduleFetch);
        categorySelect?.addEventListener('change', () => {
            if (searchInput.value.trim().length >= 2) {
                fetchSuggestions();
            }
        });
        budgetSelect?.addEventListener('change', () => {
            if (searchInput.value.trim().length >= 2) {
                fetchSuggestions();
            }
        });

        document.addEventListener('click', (event) => {
            if (!liveSearchWrap.contains(event.target)) {
                closeDropdown();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeDropdown();
            }
        });
    }
}

// Live countdown timer for Lightning Deals & Superb next-day cutoff
const countdownElements = document.querySelectorAll('[data-deal-countdown]');
if (countdownElements.length > 0) {
    let remainingSeconds = 4 * 3600 + 27 * 60 + 18;
    const formatTime = (totalSec) => {
        const hrs = String(Math.floor(totalSec / 3600)).padStart(2, '0');
        const mins = String(Math.floor((totalSec % 3600) / 60)).padStart(2, '0');
        const secs = String(totalSec % 60).padStart(2, '0');
        return `${hrs}h : ${mins}m : ${secs}s`;
    };
    window.setInterval(() => {
        remainingSeconds = remainingSeconds > 0 ? remainingSeconds - 1 : 4 * 3600 + 27 * 60 + 18;
        const formatted = formatTime(remainingSeconds);
        countdownElements.forEach((el) => {
            const prefix = el.getAttribute('data-countdown-prefix') || '';
            el.textContent = `${prefix}${formatted}`;
        });
    }, 1000);
}

const trackingStatus = document.querySelector('[data-tracking-live]');
if (trackingStatus) {
    const refreshTracking = async () => {
        try {
            const response = await fetch('api/order_status.php', {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                throw new Error(`Order updates returned ${response.status}`);
            }
            const data = await response.json();
            const statuses = ['Order received', 'Being prepared', 'On its way', 'Delivered'];
            data.orders.forEach((order) => {
                const card = document.querySelector(`.order-card[data-order-id="${order.id}"]`);
                if (!card || !statuses.includes(order.status)) {
                    return;
                }
                const currentStatus = card.querySelector('[data-order-status]');
                if (currentStatus) {
                    currentStatus.textContent = order.status;
                }
                const currentIndex = statuses.indexOf(order.status);
                card.querySelectorAll('[data-order-step]').forEach((step) => {
                    const stepIndex = statuses.indexOf(step.getAttribute('data-order-step'));
                    step.classList.toggle('is-complete', stepIndex <= currentIndex);
                    if (stepIndex === currentIndex) {
                        step.setAttribute('aria-current', 'step');
                    } else {
                        step.removeAttribute('aria-current');
                    }
                });
                const updated = card.querySelector('[data-order-updated]');
                if (updated && order.updated_at) {
                    updated.textContent = `Updated ${new Date(order.updated_at).toLocaleString()}`;
                }
            });
            trackingStatus.textContent = 'Order updates refresh automatically.';
        } catch (error) {
            console.error('CloudCart live order updates are unavailable.', error);
            trackingStatus.textContent = 'Live updates are temporarily unavailable. Refresh to see the latest tracking.';
        }
    };

    window.setInterval(refreshTracking, 20000);
}
