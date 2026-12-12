(() => {
    const isScriptDebugEnabled = () => {
        try {
            const params = new URLSearchParams(window.location.search || '');
            return params.get('script_debug') === '1';
        } catch (error) {
            return false;
        }
    };

    const showScriptDebugBadge = (data) => {
        if (!isScriptDebugEnabled()) {
            return;
        }

        const headerList = Array.isArray(data.header) ? data.header : [];
        const footerList = Array.isArray(data.footer) ? data.footer : [];

        const badge = document.createElement('div');
        badge.style.cssText = [
            'position:fixed',
            'right:12px',
            'top:12px',
            'z-index:999999',
            'background:#0f172a',
            'color:#fff',
            'padding:10px 12px',
            'border-radius:10px',
            'font:12px/1.4 monospace',
            'box-shadow:0 8px 20px rgba(0,0,0,0.25)',
            'max-width:320px',
            'white-space:pre-wrap'
        ].join(';');
        badge.textContent = `Script Manager\nPath: ${data.path || window.location.pathname}\nHeader: ${headerList.length}\nFooter: ${footerList.length}`;

        const appendBadge = () => {
            (document.body || document.documentElement).appendChild(badge);
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', appendBadge, { once: true });
        } else {
            appendBadge();
        }

        const names = [...headerList, ...footerList]
            .map((item) => item && item.name ? item.name : 'Untitled')
            .join(', ');
        console.info('[Script Manager Debug]', {
            path: data.path || window.location.pathname,
            headerCount: headerList.length,
            footerCount: footerList.length,
            scripts: names
        });
    };

    const executeInlineScriptNode = (sourceNode, targetNode) => {
        const scriptEl = document.createElement('script');
        Array.from(sourceNode.attributes).forEach((attr) => {
            scriptEl.setAttribute(attr.name, attr.value);
        });
        scriptEl.text = sourceNode.textContent || '';
        targetNode.appendChild(scriptEl);
    };

    const appendHtmlBlock = (targetNode, htmlCode) => {
        if (!targetNode || typeof htmlCode !== 'string' || htmlCode.trim() === '') {
            return;
        }

        const template = document.createElement('template');
        template.innerHTML = htmlCode;
        const nodes = Array.from(template.content.childNodes);

        nodes.forEach((node) => {
            if (node.nodeType === Node.ELEMENT_NODE && node.tagName === 'SCRIPT') {
                executeInlineScriptNode(node, targetNode);
            } else {
                targetNode.appendChild(node.cloneNode(true));
            }
        });
    };

    const hasRenderMarker = (position, scriptId) => {
        if (!position || !scriptId) {
            return false;
        }
        return !!document.head.querySelector(`meta[name="gsm-rendered-${position}-${scriptId}"]`);
    };

    const addRenderMarker = (position, scriptId) => {
        if (!position || !scriptId || hasRenderMarker(position, scriptId)) {
            return;
        }

        const marker = document.createElement('meta');
        marker.setAttribute('name', `gsm-rendered-${position}-${scriptId}`);
        marker.setAttribute('content', '1');
        marker.setAttribute('data-gsm-marker', '1');
        document.head.appendChild(marker);
    };

    const injectGlobalScriptBlocks = (targetNode, scriptBlocks, position) => {
        if (!Array.isArray(scriptBlocks) || scriptBlocks.length === 0) {
            return;
        }

        scriptBlocks.forEach((item) => {
            const scriptId = Number(item && item.id ? item.id : 0);
            if (scriptId > 0 && hasRenderMarker(position, scriptId)) {
                return;
            }
            appendHtmlBlock(targetNode, item && item.code ? item.code : '');
            if (scriptId > 0) {
                addRenderMarker(position, scriptId);
            }
        });
    };

    const loadGlobalScripts = async () => {
        try {
            const currentPath = window.location.pathname || '/';
            const response = await fetch(`global-scripts.php?path=${encodeURIComponent(currentPath)}`, {
                method: 'GET',
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();
            if (!data || data.success !== true) {
                return;
            }

            injectGlobalScriptBlocks(document.head, data.header || [], 'header');
            showScriptDebugBadge(data);

            const injectFooter = () => {
                injectGlobalScriptBlocks(document.body || document.documentElement, data.footer || [], 'footer');
            };

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', injectFooter, { once: true });
            } else {
                injectFooter();
            }
        } catch (error) {
            // Keep frontend stable if script manager endpoint fails.
        }
    };

    const runAsyncVisitorTracker = () => {
        try {
            if (window._lvpTracked) return;
            window._lvpTracked = true;

            const triggerTracking = () => {
                const siteBase = window.location.pathname.startsWith('/mb/') ? '/mb/' : '/';
                fetch(`${siteBase}track.php`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: ''
                }).catch(() => {});
            };

            if (document.readyState === 'complete') {
                triggerTracking();
            } else {
                window.addEventListener('load', triggerTracking, { once: true });
            }
        } catch (e) {}
    };

    loadGlobalScripts();
    runAsyncVisitorTracker();
})();

const initApp = () => {
    const pushFormSubmitSuccessEvent = () => {
        const params = new URLSearchParams(window.location.search || '');
        if (params.get('submitted') !== '1') {
            return;
        }

        // Guard against duplicate pushes if multiple scripts run.
        const firedKey = 'gtm_form_submit_success_fired';
        if (sessionStorage.getItem(firedKey) === '1') {
            return;
        }

        const submittedFormType = sessionStorage.getItem('last_submitted_form_type') || 'unknown';
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({
            event: 'form_submit_success',
            form_type: submittedFormType,
            page_path: window.location.pathname
        });

        sessionStorage.setItem(firedKey, '1');
        sessionStorage.removeItem('last_submitted_form_type');
    };

    pushFormSubmitSuccessEvent();

    // --- UTM & Traffic Source Tracking System ---
    const captureAndInjectTrafficSource = () => {
        const params = new URLSearchParams(window.location.search);
        const utmParams = ['utm_source', 'utm_campaign', 'utm_medium'];
        
        // 1. Capture UTMs from URL and save to sessionStorage
        utmParams.forEach(param => {
            const val = params.get(param);
            if (val) {
                sessionStorage.setItem('track_' + param, val);
            }
        });
        
        // 2. Capture initial referrer and landing page
        if (!sessionStorage.getItem('track_initial_referrer')) {
            sessionStorage.setItem('track_initial_referrer', document.referrer || 'Direct');
        }
        if (!sessionStorage.getItem('track_initial_landing_page')) {
            sessionStorage.setItem('track_initial_landing_page', window.location.pathname + window.location.search);
        }

        // 3. Inject these values as hidden inputs in all lead forms
        const leadForms = document.querySelectorAll(
            'form[action="submit-form"], form[action="submit-form.php"], form[action="/submit-form"], form[action="/submit-form.php"]'
        );

        leadForms.forEach(form => {
            const fieldsToInject = {
                'utm_source': sessionStorage.getItem('track_utm_source') || '',
                'utm_campaign': sessionStorage.getItem('track_utm_campaign') || '',
                'utm_medium': sessionStorage.getItem('track_utm_medium') || '',
                'referrer': sessionStorage.getItem('track_initial_referrer') || '',
                'landing_page': sessionStorage.getItem('track_initial_landing_page') || ''
            };

            for (const [name, val] of Object.entries(fieldsToInject)) {
                if (val === '') continue; // Skip if no value
                
                let input = form.querySelector(`input[name="${name}"]`);
                if (!input) {
                    input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    form.appendChild(input);
                }
                input.value = val;
            }
        });
    };

    captureAndInjectTrafficSource();


    // Product List Interactivity (Professional Grid)
    const productItems = document.querySelectorAll('.prod-item');

    productItems.forEach((item) => {
        item.addEventListener('click', () => {
            // Remove active class from all
            productItems.forEach(i => {
                i.classList.remove('active');
            });

            // Add active class to clicked
            item.classList.add('active');
        });
    });

    // Testimonial Avatar Interaction (Simple visual toggle)
    const avatars = document.querySelectorAll('.avatars-row img');

    avatars.forEach(avatar => {
        avatar.addEventListener('click', function () {
            avatars.forEach(a => {
                a.classList.remove('active');
                a.style.transform = 'scale(1)';
            });
            this.classList.add('active');
            this.style.transform = 'scale(1.1)';
        });
    });
    // Hero Slider Functionality
    const textSlides = document.querySelectorAll('.text-slide');
    const bgSlides = document.querySelectorAll('.hero-bg');
    let currentSlide = 0;
    const slideInterval = 5000; // 5 seconds

    function nextSlide() {
        if (
            textSlides.length < 2 ||
            bgSlides.length < 2 ||
            textSlides.length !== bgSlides.length
        ) {
            return;
        }
        textSlides[currentSlide].classList.remove('active');
        bgSlides[currentSlide].classList.remove('active');
        currentSlide = (currentSlide + 1) % textSlides.length;
        textSlides[currentSlide].classList.add('active');
        bgSlides[currentSlide].classList.add('active');
    }

    // Auto-play only when hero has matching paired slides (skips static / single-slide heroes)
    if (
        textSlides.length > 1 &&
        bgSlides.length > 1 &&
        textSlides.length === bgSlides.length
    ) {
        setInterval(nextSlide, slideInterval);
    }

    // Mobile Menu Toggle
    const hamburger = document.querySelector('.hamburger');
    const navLinks = document.querySelector('.nav-links');
    const links = document.querySelectorAll('.nav-links li');
    const closeMenuBtn = document.querySelector('.close-menu-btn');

    if (hamburger) {
        hamburger.addEventListener('click', () => {
            navLinks.classList.toggle('active');
            hamburger.classList.toggle('active');
            document.body.classList.toggle('no-scroll'); // Lock/Unlock Scroll
        });
    }

    if (closeMenuBtn) {
        closeMenuBtn.addEventListener('click', () => {
            navLinks.classList.remove('active');
            hamburger.classList.remove('active');
            document.body.classList.remove('no-scroll'); // Unlock Scroll
        });
    }

    // Mobile Dropdown Toggle
    const dropdowns = document.querySelectorAll('.dropdown');
    dropdowns.forEach(dropdown => {
        const link = dropdown.querySelector('a');
        const menu = dropdown.querySelector('.dropdown-menu');

        if (link && menu) {
            link.addEventListener('click', (e) => {
                if (window.innerWidth <= 968) {
                    // Check if click is on icon or if the link is void
                    const isIconClick = e.target.classList.contains('dropdown-icon') || e.target.closest('.dropdown-icon');
                    const isVoidLink = !link.getAttribute('href') || link.getAttribute('href') === '#';

                    // Only prevent default (toggle) if it's a void link or the icon was clicked
                    if (isVoidLink || isIconClick) {
                        e.preventDefault(); // Prevent jump to # section
                        e.stopPropagation(); // Prevent event bubbling

                        // Toggle active state
                        dropdown.classList.toggle('active');

                        // Explicitly show/hide the menu
                        if (dropdown.classList.contains('active')) {
                            menu.style.display = 'block';
                            menu.style.visibility = 'visible';
                            menu.style.opacity = '1';
                            menu.style.height = 'auto';
                        } else {
                            menu.style.display = 'none';
                        }

                        // Close other dropdowns
                        dropdowns.forEach(otherDropdown => {
                            if (otherDropdown !== dropdown) {
                                otherDropdown.classList.remove('active');
                                const otherMenu = otherDropdown.querySelector('.dropdown-menu');
                                if (otherMenu) {
                                    otherMenu.style.display = 'none';
                                }
                            }
                        });
                    }
                }
            });
        }
    });

    // Mobile Dropdown-Sub Toggle (Fix for blank submenu issue)
    const dropdownSubs = document.querySelectorAll('.dropdown-sub');
    dropdownSubs.forEach(dropdownSub => {
        const link = dropdownSub.querySelector('a');
        const subMenu = dropdownSub.querySelector('.dropdown-sub-menu');

        if (link && subMenu) {
            link.addEventListener('click', (e) => {
                if (window.innerWidth <= 968) {
                    // Check if click is on icon or if the link is void
                    const isIconClick = e.target.classList.contains('dropdown-sub-icon') || e.target.closest('.dropdown-sub-icon');
                    const isVoidLink = !link.getAttribute('href') || link.getAttribute('href') === '#';

                    if (isVoidLink || isIconClick) {
                        e.preventDefault(); // Prevent navigation
                        e.stopPropagation(); // Prevent parent dropdown from closing

                        // Toggle active state
                        dropdownSub.classList.toggle('active');

                        // Ensure submenu is visible
                        if (dropdownSub.classList.contains('active')) {
                            subMenu.style.display = 'block';
                            subMenu.style.visibility = 'visible';
                            subMenu.style.opacity = '1';
                        }

                        // Close other dropdown-subs in the same parent
                        const parentDropdown = dropdownSub.closest('.dropdown');
                        if (parentDropdown) {
                            const siblings = parentDropdown.querySelectorAll('.dropdown-sub');
                            siblings.forEach(sibling => {
                                if (sibling !== dropdownSub) {
                                    sibling.classList.remove('active');
                                    const siblingMenu = sibling.querySelector('.dropdown-sub-menu');
                                    if (siblingMenu) {
                                        siblingMenu.style.display = 'none';
                                    }
                                }
                            });
                        }
                    }
                }
            });
        }
    });

    // Close mobile menu when clicking outside or on a direct link
    document.addEventListener('click', (e) => {
        if (window.innerWidth <= 968) {
            const navLinks = document.querySelector('.nav-links');
            const hamburger = document.querySelector('.hamburger');

            // If clicking outside menu and menu is open, close it
            if (navLinks && navLinks.classList.contains('active')) {
                if (!navLinks.contains(e.target) && !hamburger.contains(e.target)) {
                    // Only close if clicking on a direct link (not dropdown toggle)
                    if (e.target.tagName === 'A' && !e.target.closest('.dropdown') && !e.target.closest('.dropdown-sub')) {
                        navLinks.classList.remove('active');
                        hamburger.classList.remove('active');
                        document.body.classList.remove('no-scroll');
                    }
                }
            }
        }
    });

    // Smart Solutions Interactivity
    const solItems = document.querySelectorAll('.sol-item');
    const solMainImg = document.querySelector('.sol-main-img');

    if (solItems.length > 0 && solMainImg) {
        solItems.forEach(item => {
            item.addEventListener('click', function () {
                // 1. Remove active class from all
                solItems.forEach(i => i.classList.remove('active'));

                // 2. Add active class to clicked
                this.classList.add('active');

                // 3. Get new image source
                const newImage = this.getAttribute('data-image');

                // 4. Fade out, change src, fade in
                if (newImage) {
                    solMainImg.style.opacity = '0';
                    setTimeout(() => {
                        solMainImg.src = newImage;
                        solMainImg.onload = () => {
                            solMainImg.style.opacity = '1';
                        };
                    }, 300); // Wait for CSS transition
                }
            });
        });
    }

    // Dynamic Testimonials
    const testimonials = [
        {
            text: "Recently got solar installed and have to say excellent service from start to finish, from the moment Shaun called to us till the install and completion he kept us updated as did the office staff couldn't recommend LVP enough first class",
            name: "Dermot Behan",
            role: "Verified Customer",
            avatar: "/assets/images/unnamed.png",
            image: "/assets/images/hero_installation.png"
        },
        {
            text: "I got a Thermodynamic Solar Box System installed... It basically is a solar water heating system that provides hot water 24/7.. It is now May 6th and definitely ,so far so good... The LVP team arrived out early and were quick and clean with the installation... From begining to end it was a seamless process and I would thoroughly recommend LVP to everyone for their solar installation..",
            name: "Noel Donovan",
            role: "Thermodynamic System",
            avatar: "/assets/images/unnamed1.png",
            image: "/assets/images/hero_family.png"
        },
        {
            text: "This company was super easy to deal from start to finish, I was told, that takes 6 to 8 weeks to get panels install, but they did a job in 4 weeks, guys was very fast and neat, all grant paperwork submitted straight away, highly recommending this company",
            name: "Arunas Aukscionis",
            role: "Solar PV Installation",
            avatar: "/assets/images/unnamed2.png",
            image: "/assets/images/worker_roof.png"
        }
    ];

    const avatarImages = document.querySelectorAll('.avatars-row img');
    const tCard = document.querySelector('.testimonial-card-large');
    const tQuote = tCard ? tCard.querySelector('h3') : null;
    const tAuthorImg = tCard ? tCard.querySelector('.t-author img') : null;
    const tAuthorName = tCard ? tCard.querySelector('.t-author strong') : null;
    const tAuthorRole = tCard ? tCard.querySelector('.t-author span') : null;
    const tBigImage = tCard ? tCard.querySelector('.t-image img') : null;
    const dots = document.querySelectorAll('.dot');

    let currentTestimonialIndex = 3; // Default active index
    let autoSlideInterval;

    function updateTestimonial(index) {
        // Prevent out of bounds
        if (index < 0) index = testimonials.length - 1;
        if (index >= testimonials.length) index = 0;
        currentTestimonialIndex = index;

        // Update Avatars Active State
        avatarImages.forEach((img, i) => {
            img.classList.remove('active');
            if (i === index) img.classList.add('active');
        });

        // Update Dots Active State
        dots.forEach((dot, i) => {
            dot.classList.remove('active');
            if (i === index) dot.classList.add('active');
        });

        // Update Content with Fade
        if (tCard) {
            tCard.style.opacity = '0.5';
            setTimeout(() => {
                const data = testimonials[index];
                if (tQuote) tQuote.textContent = `"${data.text}"`;
                if (tAuthorName) tAuthorName.textContent = data.name;
                if (tAuthorRole) tAuthorRole.textContent = data.role;
                if (tAuthorImg) tAuthorImg.src = data.avatar;
                if (tBigImage) tBigImage.src = data.image;

                tCard.style.opacity = '1';
            }, 300);
        }
    }

    function startAutoSlide() {
        clearInterval(autoSlideInterval);
        autoSlideInterval = setInterval(() => {
            updateTestimonial(currentTestimonialIndex + 1);
        }, 5000);
    }

    // Avatar Clicks
    if (avatarImages.length > 0) {
        avatarImages.forEach((img, index) => {
            img.addEventListener('click', () => {
                updateTestimonial(index);
                startAutoSlide(); // Reset timer
            });
        });
    }

    // Dot Clicks
    if (dots.length > 0) {
        dots.forEach((dot, index) => {
            dot.addEventListener('click', () => {
                updateTestimonial(index);
                startAutoSlide(); // Reset timer
            });
        });
    }

    // Start Auto Slide
    startAutoSlide();

    // Components Section Interaction (Brand Logos -> Highlight Image)
    const brandItems = document.querySelectorAll('.brand-item');
    const highlightImg = document.querySelector('.product-highlight-slider .product-img');

    if (brandItems.length > 0 && highlightImg) {
        brandItems.forEach(item => {
            item.addEventListener('click', () => {
                // Remove active class from all
                brandItems.forEach(b => b.classList.remove('active'));

                // Add active to clicked
                item.classList.add('active');

                // Get the new image source
                const newSrc = item.getAttribute('data-highlight-src');

                if (newSrc) {
                    // Fade out
                    highlightImg.style.opacity = '0';
                    highlightImg.style.transform = 'scale(0.95)';

                    setTimeout(() => {
                        highlightImg.src = newSrc;
                        // Fade in
                        highlightImg.onload = () => {
                            highlightImg.style.opacity = '1';
                            highlightImg.style.transform = 'scale(1)';
                        };
                        // Fallback if cached
                        if (highlightImg.complete) {
                            highlightImg.style.opacity = '1';
                            highlightImg.style.transform = 'scale(1)';
                        }
                    }, 300);
                }
            });
        });
    }
    // Scroll Header Effect
    const navbar = document.querySelector('.navbar');
    if (navbar && !navbar.classList.contains('always-scrolled')) {
        window.addEventListener('scroll', () => {
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });
    }

    // 30-Second Popup Logic
    // Popup Logic with Recurring Timer
    const popup = document.getElementById('leadPopup');
    const closeBtn = document.querySelector('.popup-close');
    const popupForm = document.querySelector('.popup-form-new');

    if (popup && closeBtn) {
        let popupCount = 0;
        let popupTimer;

        const showPopup = () => {
            popup.classList.add('show');
            popupCount++;
        };

        const schedulePopup = () => {
            let delay;
            if (popupCount === 0) {
                delay = 60000; // First time: 1 minute
            } else {
                delay = 120000; // Subsequent times: 2 minutes
            }

            // Clear any existing just in case
            clearTimeout(popupTimer);
            popupTimer = setTimeout(showPopup, delay);
        };

        // Initial Start
        schedulePopup();

        // Close functionality (X button)
        closeBtn.addEventListener('click', () => {
            popup.classList.remove('show');
            // Re-schedule on close
            schedulePopup();
        });

        // Close on outside click
        popup.addEventListener('click', (e) => {
            if (e.target === popup) {
                popup.classList.remove('show');
                // Re-schedule on close
                schedulePopup();
            }
        });

        // Form submission
        // Form submission handled by backend action="submit-form.php"
        // if (popupForm) {
        //     popupForm.addEventListener('submit', (e) => {
        //         // Allow default submission
        //     });
        // }
    }

    // Ensure lead forms have separate Street + Eircode inputs.
    const ensureLeadAddressFields = (form) => {
        if (!form) {
            return;
        }

        const formTypeField = form.querySelector('input[name="form_type"]');
        const formType = formTypeField ? String(formTypeField.value || '').trim() : '';
        if (formType !== 'quote_request' && formType !== 'product_query') {
            return;
        }

        const addressInput = form.querySelector('input[name="address"]');
        if (!addressInput) {
            return;
        }

        if (!addressInput.getAttribute('placeholder') || /address/i.test(addressInput.getAttribute('placeholder') || '')) {
            addressInput.setAttribute('placeholder', 'Street Address');
        }
        addressInput.setAttribute('autocomplete', 'street-address');

        const addressContainer = addressInput.parentElement;
        const streetLabel = addressContainer ? addressContainer.querySelector('label') : null;
        if (streetLabel) {
            streetLabel.textContent = 'Street Address';
        }
        let row = form.querySelector('.lead-address-row');
        if (!row) {
            row = document.createElement('div');
            row.className = addressContainer && addressContainer.classList.contains('form-group')
                ? 'form-row lead-address-row'
                : 'lead-address-row';
            if (!row.classList.contains('form-row')) {
                row.style.display = 'grid';
                row.style.gridTemplateColumns = 'repeat(2, minmax(0, 1fr))';
                row.style.gap = '12px';
                row.style.width = '100%';
            }

            if (addressContainer) {
                addressContainer.insertAdjacentElement('beforebegin', row);
                row.appendChild(addressContainer);
            } else {
                addressInput.insertAdjacentElement('beforebegin', row);
                row.appendChild(addressInput);
            }
        }

        const existingEircode = form.querySelector('input[name="eircode"]');
        if (existingEircode) {
            const existingWrap = existingEircode.parentElement;
            if (existingWrap && existingWrap !== row) {
                row.appendChild(existingWrap);
            } else if (!existingWrap || existingWrap === form) {
                row.appendChild(existingEircode);
            }
            if (streetLabel && existingWrap) {
                let eirLabel = existingWrap.querySelector('label');
                if (!eirLabel) {
                    eirLabel = document.createElement('label');
                    eirLabel.textContent = 'Eircode';
                    existingWrap.insertBefore(eirLabel, existingWrap.firstChild);
                }
            }
            return;
        }

        const eircodeInput = document.createElement('input');
        eircodeInput.type = 'text';
        eircodeInput.name = 'eircode';
        eircodeInput.placeholder = 'Eircode';
        eircodeInput.autocomplete = 'postal-code';
        eircodeInput.className = addressInput.className || '';
        const styleAttr = addressInput.getAttribute('style');
        if (styleAttr) {
            eircodeInput.setAttribute('style', styleAttr);
        }
        if (addressInput.required) eircodeInput.required = true;

        if (addressContainer && addressContainer.tagName === 'DIV') {
            const eircodeContainer = document.createElement('div');
            eircodeContainer.className = addressContainer.className || '';
            if (streetLabel) {
                const eircodeLabel = document.createElement('label');
                eircodeLabel.textContent = 'Eircode';
                eircodeContainer.appendChild(eircodeLabel);
            }
            eircodeContainer.appendChild(eircodeInput);
            row.appendChild(eircodeContainer);
        } else {
            row.appendChild(eircodeInput);
        }
    };

    const getPhoneValidationError = (value) => {
        const digits = String(value || '').replace(/\D+/g, '');
        if (digits.length < 7) {
            return 'Please enter a valid phone number.';
        }
        return '';
    };

    const getEmailValidationError = (value) => {
        const email = String(value || '').trim();
        if (email === '') {
            return '';
        }
        const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
        if (!emailPattern.test(email)) {
            return 'Please enter a valid email address.';
        }
        return '';
    };

    const ensurePhoneErrorNode = (phoneInput) => {
        if (!phoneInput) return null;
        let errorNode = phoneInput.parentElement
            ? phoneInput.parentElement.querySelector('.phone-validation-error')
            : null;
        if (errorNode) return errorNode;

        errorNode = document.createElement('div');
        errorNode.className = 'phone-validation-error';
        errorNode.style.color = '#d93025';
        errorNode.style.fontSize = '12px';
        errorNode.style.marginTop = '6px';
        errorNode.style.display = 'none';

        phoneInput.insertAdjacentElement('afterend', errorNode);
        return errorNode;
    };

    const setPhoneError = (phoneInput, errorMessage) => {
        if (!phoneInput) return;
        const errorNode = ensurePhoneErrorNode(phoneInput);
        if (!errorNode) return;

        phoneInput.setCustomValidity(errorMessage || '');
        if (errorMessage) {
            errorNode.textContent = errorMessage;
            errorNode.style.display = 'block';
            phoneInput.setAttribute('aria-invalid', 'true');
        } else {
            errorNode.textContent = '';
            errorNode.style.display = 'none';
            phoneInput.removeAttribute('aria-invalid');
        }
    };

    const ensureEmailErrorNode = (emailInput) => {
        if (!emailInput) return null;
        let errorNode = emailInput.parentElement
            ? emailInput.parentElement.querySelector('.email-validation-error')
            : null;
        if (errorNode) return errorNode;

        errorNode = document.createElement('div');
        errorNode.className = 'email-validation-error';
        errorNode.style.color = '#d93025';
        errorNode.style.fontSize = '12px';
        errorNode.style.marginTop = '6px';
        errorNode.style.display = 'none';

        emailInput.insertAdjacentElement('afterend', errorNode);
        return errorNode;
    };

    const setEmailError = (emailInput, errorMessage) => {
        if (!emailInput) return;
        const errorNode = ensureEmailErrorNode(emailInput);
        if (!errorNode) return;

        emailInput.setCustomValidity(errorMessage || '');
        if (errorMessage) {
            errorNode.textContent = errorMessage;
            errorNode.style.display = 'block';
            emailInput.setAttribute('aria-invalid', 'true');
        } else {
            errorNode.textContent = '';
            errorNode.style.display = 'none';
            emailInput.removeAttribute('aria-invalid');
        }
    };

    // Prevent rapid multi-click submissions for lead forms.
    const leadForms = document.querySelectorAll(
        'form[action="submit-form"], form[action="submit-form.php"], form[action="/submit-form"], form[action="/submit-form.php"]'
    );
    leadForms.forEach((form) => {
        ensureLeadAddressFields(form);
        const emailInput = form.querySelector('input[name="email"]');
        if (emailInput) {
            ensureEmailErrorNode(emailInput);
            emailInput.addEventListener('input', () => {
                setEmailError(emailInput, getEmailValidationError(emailInput.value));
            });
            emailInput.addEventListener('blur', () => {
                setEmailError(emailInput, getEmailValidationError(emailInput.value));
            });
        }

        const phoneInput = form.querySelector('input[name="phone"]');
        if (phoneInput) {
            ensurePhoneErrorNode(phoneInput);
            phoneInput.addEventListener('input', () => {
                setPhoneError(phoneInput, getPhoneValidationError(phoneInput.value));
            });
            phoneInput.addEventListener('blur', () => {
                setPhoneError(phoneInput, getPhoneValidationError(phoneInput.value));
            });
        }

        form.addEventListener('submit', (e) => {
            if (emailInput) {
                const emailError = getEmailValidationError(emailInput.value);
                setEmailError(emailInput, emailError);
                if (emailError) {
                    e.preventDefault();
                    emailInput.reportValidity();
                    return;
                }
            }

            if (phoneInput) {
                const phoneError = getPhoneValidationError(phoneInput.value);
                setPhoneError(phoneInput, phoneError);
                if (phoneError) {
                    e.preventDefault();
                    phoneInput.reportValidity();
                    return;
                }
            }

            if (form.dataset.submitting === '1') {
                e.preventDefault();
                return;
            }
            form.dataset.submitting = '1';

            const formTypeField = form.querySelector('input[name="form_type"]');
            if (formTypeField && formTypeField.value) {
                sessionStorage.setItem('last_submitted_form_type', formTypeField.value);
            }
            sessionStorage.removeItem('gtm_form_submit_success_fired');

            const submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
            submitButtons.forEach((btn) => {
                btn.disabled = true;
            });
        });
    });


    // FAQ Accordion Interactivity
    const faqItems = document.querySelectorAll('.faq-item');
    
    faqItems.forEach(item => {
        const btn = item.querySelector('.faq-btn');
        if(btn) {
            btn.addEventListener('click', () => {
                // Close other open faqs
                faqItems.forEach(otherItem => {
                    if (otherItem !== item && otherItem.classList.contains('active')) {
                        otherItem.classList.remove('active');
                        otherItem.querySelector('.faq-content').style.maxHeight = null;
                        otherItem.querySelector('.faq-content').style.paddingBottom = "0";
                    }
                });
                
                // Toggle current faq
                item.classList.toggle('active');
                const content = item.querySelector('.faq-content');
                if (item.classList.contains('active')) {
                    content.style.maxHeight = content.scrollHeight + 40 + "px";
                    content.style.paddingBottom = "20px";
                } else {
                    content.style.maxHeight = null;
                    content.style.paddingBottom = "0";
                }
            });
        }
    });



    // Listen for successful chatbot lead submissions from the chatbot iframe
    // and expose a visible DOM marker (.chatbot-lead-success) for GTM Element Visibility.
    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin) {
            return;
        }
        const isChatbotSuccess = event.data === 'chatbotLeadSuccess'
            || (event.data && typeof event.data === 'object' && event.data.type === 'chatbotLeadSuccess');
        if (!isChatbotSuccess) {
            return;
        }
        if (!document.querySelector('.chatbot-lead-success')) {
            const marker = document.createElement('div');
            marker.className = 'chatbot-lead-success';
            marker.setAttribute('aria-hidden', 'true');
            marker.style.cssText = 'position:fixed;bottom:0;right:0;width:1px;height:1px;opacity:0;pointer-events:none;z-index:-1;';
            document.body.appendChild(marker);
        }
    });

};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initApp);
} else {
    initApp();
}
