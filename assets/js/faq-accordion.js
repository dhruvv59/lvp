/**
 * FAQ Accordion Script - LVP Renewables
 * Ensures only one FAQ is open at a time across all pages
 * Supports both chevron-down and plus/minus icon styles
 */
(function() {
    'use strict';
    
    // Wait for DOM to be ready
    function initFaqAccordion() {
        const allFaqItems = document.querySelectorAll('.faq-grid .faq-item, .faq-item');
        
        if(allFaqItems.length === 0) {
            return; // No FAQs on this page
        }
        
        // Initialize all FAQ answers as closed
        allFaqItems.forEach(item => {
            const answer = item.querySelector('p, .faq-answer');
            if(answer) {
                answer.style.maxHeight = '0';
                answer.style.overflow = 'hidden';
                answer.style.transition = 'max-height 0.4s ease, opacity 0.3s ease';
                answer.style.opacity = '0';
                answer.style.display = answer.classList.contains('faq-answer') ? '' : 'none';
            }
        });
        
        // Add click handler to each FAQ item
        allFaqItems.forEach(clickedItem => {
            // Remove any existing click handlers to prevent duplicates
            const newItem = clickedItem.cloneNode(true);
            clickedItem.parentNode.replaceChild(newItem, clickedItem);
            
            newItem.addEventListener('click', function(e) {
                // Don't trigger if clicking on a link inside FAQ
                if(e.target.tagName === 'A') return;
                
                const clickedAnswer = this.querySelector('p, .faq-answer');
                const clickedIcon = this.querySelector('.fa-chevron-down, .fa-plus, .fa-minus, .faq-icon');
                const isCurrentlyOpen = clickedAnswer && (
                    (clickedAnswer.style.maxHeight && clickedAnswer.style.maxHeight !== '0px') ||
                    (clickedAnswer.style.display === 'block')
                );
                
                // Close all other FAQs
                document.querySelectorAll('.faq-grid .faq-item, .faq-item').forEach(otherItem => {
                    if(otherItem !== newItem) {
                        const otherAnswer = otherItem.querySelector('p, .faq-answer');
                        const otherIcon = otherItem.querySelector('.fa-chevron-down, .fa-plus, .fa-minus, .faq-icon');
                        
                        if(otherAnswer) {
                            otherAnswer.style.maxHeight = '0';
                            otherAnswer.style.opacity = '0';
                            if(!otherAnswer.classList.contains('faq-answer')) {
                                setTimeout(() => {
                                    otherAnswer.style.display = 'none';
                                }, 300);
                            }
                        }
                        
                        if(otherIcon) {
                            otherIcon.style.transform = 'rotate(0deg)';
                            // Handle plus/minus icons
                            if(otherIcon.classList.contains('fa-minus')) {
                                otherIcon.classList.remove('fa-minus');
                                otherIcon.classList.add('fa-plus');
                            }
                        }
                    }
                });
                
                // Toggle clicked FAQ
                if(isCurrentlyOpen) {
                    // Close clicked item
                    clickedAnswer.style.maxHeight = '0';
                    clickedAnswer.style.opacity = '0';
                    
                    if(clickedIcon) {
                        clickedIcon.style.transform = 'rotate(0deg)';
                        // Handle plus/minus icons
                        if(clickedIcon.classList.contains('fa-minus')) {
                            clickedIcon.classList.remove('fa-minus');
                            clickedIcon.classList.add('fa-plus');
                        }
                    }
                    
                    if(!clickedAnswer.classList.contains('faq-answer')) {
                        setTimeout(() => {
                            clickedAnswer.style.display = 'none';
                        }, 300);
                    }
                } else {
                    // Open clicked item
                    if(!clickedAnswer.classList.contains('faq-answer')) {
                        clickedAnswer.style.display = 'block';
                    }
                    
                    setTimeout(() => {
                        clickedAnswer.style.maxHeight = clickedAnswer.scrollHeight + 'px';
                        clickedAnswer.style.opacity = '1';
                    }, 10);
                    
                    if(clickedIcon) {
                        clickedIcon.style.transform = 'rotate(180deg)';
                        // Handle plus/minus icons
                        if(clickedIcon.classList.contains('fa-plus')) {
                            clickedIcon.classList.remove('fa-plus');
                            clickedIcon.classList.add('fa-minus');
                        }
                    }
                }
            });
        });
    }
    
    // Initialize when DOM is ready
    if(document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFaqAccordion);
    } else {
        initFaqAccordion();
    }
})();
