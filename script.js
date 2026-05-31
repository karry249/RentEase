(function () {
    'use strict';

    document.querySelectorAll('a[href^="#"]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            var target = document.querySelector(link.getAttribute('href'));
            if (target) {
                event.preventDefault();
                target.scrollIntoView({ behavior: 'smooth' });
            }
        });
    });

    var menuButton = document.querySelector('.menu-toggle');
    var navigation = document.querySelector('.nav-links');
    if (menuButton && navigation) {
        menuButton.addEventListener('click', function () {
            var opened = navigation.classList.toggle('open');
            menuButton.setAttribute('aria-expanded', String(opened));
        });
    }

    var searchInput = document.getElementById('searchInput');
    var categoryFilter = document.getElementById('categoryFilter');
    if (searchInput) {
        var searchableCards = document.querySelectorAll('#listingGrid .item-card[data-search]');
        var noResults = document.getElementById('noResults');
        function filterListings() {
            var query = searchInput.value.trim().toLowerCase();
            var category = categoryFilter ? categoryFilter.value.trim().toLowerCase() : '';
            var matches = 0;
            searchableCards.forEach(function (card) {
                var matchesText = card.dataset.search.indexOf(query) !== -1;
                var matchesCategory = !category || card.dataset.category === category;
                var shown = matchesText && matchesCategory;
                card.hidden = !shown;
                if (shown) {
                    matches++;
                }
            });
            if (noResults) {
                noResults.hidden = matches !== 0 || searchableCards.length === 0;
            }
        }
        searchInput.addEventListener('input', filterListings);
        if (categoryFilter) {
            categoryFilter.addEventListener('change', filterListings);
        }
    }

    var revealItems = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window) {
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('show');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.15 });
        revealItems.forEach(function (item) { observer.observe(item); });
    } else {
        revealItems.forEach(function (item) { item.classList.add('show'); });
    }

    document.querySelectorAll('[data-tab-group]').forEach(function (tabGroup) {
        var tabButtons = tabGroup.querySelectorAll('[data-tab-target]');
        var tabPanels = tabGroup.querySelectorAll('[data-tab-panel]');

        tabButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                var selectedPanel = button.dataset.tabTarget;
                tabButtons.forEach(function (tabButton) {
                    var active = tabButton === button;
                    tabButton.classList.toggle('active', active);
                    tabButton.setAttribute('aria-selected', String(active));
                });
                tabPanels.forEach(function (panel) {
                    var active = panel.dataset.tabPanel === selectedPanel;
                    panel.classList.toggle('active', active);
                    panel.hidden = !active;
                });
            });
        });
    });

    var imageInput = document.getElementById('imageFiles') || document.getElementById('imageFile');
    var imagePreview = document.getElementById('imagePreview');
    if (imageInput && imagePreview) {
        imageInput.addEventListener('change', function () {
            var file = imageInput.files[0];
            if (file && file.type.indexOf('image/') === 0) {
                var reader = new FileReader();
                reader.onload = function (event) {
                    imagePreview.src = event.target.result;
                };
                reader.readAsDataURL(file);
            }
        });
    }

    var bookingForm = document.getElementById('bookingForm');
    if (bookingForm) {
        var startInput = document.getElementById('startDate');
        var endInput = document.getElementById('endDate');
        var totalOutput = document.getElementById('bookingTotal');
        var rentalCostOutput = document.getElementById('rentalCost');
        var bookingError = document.getElementById('bookingError');
        var price = Number(bookingForm.dataset.dailyPrice || 0);
        var weeklyPrice = Number(bookingForm.dataset.weeklyPrice || (price * 7));

        function rentalDays() {
            if (!startInput.value || !endInput.value) {
                return 0;
            }
            var start = new Date(startInput.value + 'T00:00:00');
            var end = new Date(endInput.value + 'T00:00:00');
            return Math.floor((end - start) / 86400000) + 1;
        }

        function updateBookingTotal() {
            if (startInput.value) {
                endInput.min = startInput.value;
            }
            var days = rentalDays();
            if (days > 0) {
                var rentalCost = (Math.floor(days / 7) * weeklyPrice) + ((days % 7) * price);
                rentalCostOutput.textContent = '$' + rentalCost.toFixed(2) + ' (' + days + ' day(s))';
                totalOutput.textContent = '$' + rentalCost.toFixed(2);
                bookingError.textContent = '';
            } else if (startInput.value && endInput.value) {
                rentalCostOutput.textContent = 'Select valid dates';
                totalOutput.textContent = 'Select valid dates';
                bookingError.textContent = 'The end date cannot be before the start date.';
            } else {
                rentalCostOutput.textContent = 'Select dates';
                totalOutput.textContent = 'Select dates';
            }
        }

        startInput.addEventListener('change', updateBookingTotal);
        endInput.addEventListener('change', updateBookingTotal);
        document.querySelectorAll('[data-rental-days]').forEach(function (button) {
            button.addEventListener('click', function () {
                var days = Number(button.dataset.rentalDays);
                var start = startInput.value ? new Date(startInput.value + 'T00:00:00') : new Date();
                start.setHours(0, 0, 0, 0);
                var end = new Date(start);
                end.setDate(end.getDate() + days - 1);

                function formatDate(date) {
                    var month = String(date.getMonth() + 1).padStart(2, '0');
                    var day = String(date.getDate()).padStart(2, '0');
                    return date.getFullYear() + '-' + month + '-' + day;
                }

                startInput.value = formatDate(start);
                endInput.value = formatDate(end);
                document.querySelectorAll('[data-rental-days]').forEach(function (option) {
                    option.classList.toggle('active', option === button);
                });
                updateBookingTotal();
            });
        });
        updateBookingTotal();
        bookingForm.addEventListener('submit', function (event) {
            if (rentalDays() <= 0) {
                event.preventDefault();
                bookingError.textContent = 'Select a valid rental period before continuing.';
            }
        });
    }

    var galleryMainImage = document.getElementById('galleryMainImage');
    document.querySelectorAll('[data-gallery-image]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (!galleryMainImage) {
                return;
            }
            galleryMainImage.src = button.dataset.galleryImage;
            document.querySelectorAll('[data-gallery-image]').forEach(function (thumb) {
                thumb.classList.toggle('active', thumb === button);
            });
        });
    });

    var cardNumber = document.getElementById('cardNumber');
    if (cardNumber) {
        var cardNumberError = document.getElementById('cardNumberError');
        function validateCardNumber(showMessage) {
            var digits = cardNumber.value.replace(/\s/g, '');
            var valid = /^\d{12,16}$/.test(digits);
            cardNumber.setCustomValidity(valid ? '' : 'Enter a numeric card number containing 12 to 16 digits.');
            if (cardNumberError) {
                cardNumberError.textContent = showMessage && !valid ? cardNumber.validationMessage : '';
            }
            return valid;
        }
        cardNumber.addEventListener('input', function () {
            var digits = cardNumber.value.replace(/\D/g, '').slice(0, 16);
            cardNumber.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
            validateCardNumber(false);
        });
        cardNumber.addEventListener('blur', function () {
            validateCardNumber(true);
        });
        var paymentForm = document.getElementById('paymentForm');
        if (paymentForm) {
            paymentForm.addEventListener('submit', function (event) {
                if (!validateCardNumber(true)) {
                    event.preventDefault();
                    cardNumber.focus();
                }
            });
        }
    }

    var expiry = document.getElementById('expiry');
    if (expiry) {
        expiry.addEventListener('input', function () {
            var digits = expiry.value.replace(/\D/g, '').slice(0, 4);
            expiry.value = digits.length > 2 ? digits.slice(0, 2) + '/' + digits.slice(2) : digits;
        });
    }

    var cvv = document.getElementById('cvv');
    if (cvv) {
        cvv.addEventListener('input', function () {
            cvv.value = cvv.value.replace(/\D/g, '').slice(0, 4);
        });
    }

    var agreement = document.getElementById('agreement');
    var payButton = document.getElementById('payButton');
    if (agreement && payButton) {
        function updatePayButton() {
            payButton.disabled = !agreement.checked;
        }
        agreement.addEventListener('change', updatePayButton);
        updatePayButton();
    }

    document.querySelectorAll('[data-modal-open]').forEach(function (button) {
        button.addEventListener('click', function () {
            var modal = document.getElementById(button.dataset.modalOpen);
            if (modal) {
                modal.hidden = false;
                document.body.classList.add('modal-open');
            }
        });
    });
    document.querySelectorAll('[data-modal-close]').forEach(function (button) {
        button.addEventListener('click', function () {
            var modal = button.closest('.modal-backdrop');
            if (modal) {
                modal.hidden = true;
                document.body.classList.remove('modal-open');
            }
        });
    });
    document.querySelectorAll('.modal-backdrop').forEach(function (modal) {
        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                modal.hidden = true;
                document.body.classList.remove('modal-open');
            }
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            document.querySelectorAll('.modal-backdrop:not([hidden])').forEach(function (modal) {
                modal.hidden = true;
            });
            document.body.classList.remove('modal-open');
        }
    });

    document.querySelectorAll('[data-guarantee-form]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (event.submitter && event.submitter.value !== 'complete') {
                return;
            }
            var condition = form.querySelector('[name="return_condition"]');
            var consent = form.querySelector('[name="confirm_guarantee_charge"]');
            if (!condition || condition.value === 'returned_safely') {
                if (consent) {
                    consent.checked = false;
                }
                return;
            }
            if (!consent || !consent.checked) {
                event.preventDefault();
                window.alert('Confirm the refundable security deposit charge before recording damage or loss.');
                return;
            }
            var amount = form.dataset.guaranteeAmount || '0.00';
            if (!window.confirm('Apply the refundable security deposit charge of $' + amount + ' for this return outcome? This will be added to the renter payment history.')) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-confirm]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            if (!window.confirm(button.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });
}());
