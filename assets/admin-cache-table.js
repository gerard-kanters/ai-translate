/**
 * AI Translate Cache Management Table JavaScript
 * 
 * Handles AJAX interactions for the cache management table
 */

jQuery(document).ready(function($) {
    'use strict';
    
    // Debug: Check if ajaxurl is available
    var ajaxUrl = (typeof aiTranslateCacheTable !== 'undefined' && aiTranslateCacheTable.ajaxurl) ? aiTranslateCacheTable.ajaxurl : (typeof ajaxurl !== 'undefined' ? ajaxurl : null);
    if (!ajaxUrl) {
        console.error('AI Translate Cache Table: ajaxurl not found!');
    }


    /**
     * Show a message on the page instead of a browser dialog. Uses its own class rather than
     * WordPress's .notice, which some sites hide with CSS. Replaces the messages already shown,
     * unless keep is set.
     */
    function notify(message, type, keep) {
        const $host = $('#cache').length ? $('#cache') : $('.wrap').first();
        const $note = $('<div class="ai-translate-notice" role="status"></div>')
            .addClass('ai-translate-notice--' + (type || 'success'))
            .append($('<span></span>').text(message))
            .append($('<button type="button" class="ai-translate-notice-dismiss" aria-label="Dismiss">&times;</button>'));
        if (!keep) {
            $host.find('.ai-translate-notice').remove();
        }
        $host.prepend($note);
        $note.on('click', '.ai-translate-notice-dismiss', function() {
            $note.remove();
        });
    }

    // Delete and Warm actions that are still running. Reloading the page aborts their requests,
    // so the page is only reloaded once the last one has ended.
    let runningJobs = 0;
    let reloadNeeded = false;
    const jobMessages = [];

    /**
     * Register a Delete or Warm action; the first one clears the messages of earlier actions.
     * The label is what endJob puts back on the button.
     */
    function startJob($button, label) {
        $button.data('jobLabel', label);
        if (runningJobs === 0 && !reloadNeeded) {
            jobMessages.length = 0;
            $('.ai-translate-notice').remove();
        }
        runningJobs++;
    }

    /**
     * End a Delete or Warm action: restore its button, show the result, and refresh the page when no other action is
     * running. The messages are kept in sessionStorage and shown again after the reload.
     */
    function endJob($button, message, type, changed) {
        const title = $button.closest('tr').find('strong').first().text().trim();
        const text = title ? title + ': ' + message : message;
        $button.prop('disabled', false).html($button.data('jobLabel'));
        runningJobs--;
        jobMessages.push({ message: text, type: type });
        notify(text, type, true);

        // Short delay so the result is visible; an action started meanwhile postpones the reload.
        reloadNeeded = reloadNeeded || changed;
        setTimeout(reloadWhenIdle, 600);
    }

    function reloadWhenIdle() {
        if (runningJobs > 0 || !reloadNeeded) {
            return;
        }
        try {
            sessionStorage.setItem('aiTranslateNotice', JSON.stringify(jobMessages));
        } catch (e) {
            // sessionStorage unavailable: the messages are lost with the reload
        }
        location.reload();
    }

    // For admin-page.js, which reloads this tab after clearing the cache of a language.
    window.aiTranslateReloadCacheTab = function() {
        reloadNeeded = true;
        reloadWhenIdle();
    };

    // Pages whose Warm Cache has not finished yet, kept in sessionStorage: the browser drives the
    // warming language by language, so without this a reload would silently end it halfway.
    const WARMING_KEY = 'aiTranslateWarming';

    function unfinishedWarmings() {
        try {
            const ids = JSON.parse(sessionStorage.getItem(WARMING_KEY));
            return Array.isArray(ids) ? ids : [];
        } catch (e) {
            return [];
        }
    }

    function rememberWarming(postId, active) {
        const ids = unfinishedWarmings().filter(function(id) {
            return id !== postId;
        });
        if (active) {
            ids.push(postId);
        }
        try {
            sessionStorage.setItem(WARMING_KEY, JSON.stringify(ids));
        } catch (e) {
            // sessionStorage unavailable: warming works, but does not resume after a reload
        }
    }

    /** Continue after a reload. Languages that are already cached are skipped by the server. */
    function resumeWarmings() {
        const ids = unfinishedWarmings();
        $('.ai-translate-warm-cache').filter(function() {
            return ids.includes($(this).data('post-id'));
        }).trigger('click');
    }

    /** Show the number of cached languages in the row of a page. */
    function setRowStatus($row, cached) {
        const $status = $row.find('.ai-translate-status');
        const total = parseInt($status.attr('data-total'), 10) || 0;
        const count = Math.min(cached, total);
        const state = count === 0 ? '0' : (count >= total ? '100' : 'partial');
        const statusTmpl = aiTranslateCacheTable?.strings?.statusOf || '%1$s of %2$s';
        $status.removeClass('ai-translate-status-0 ai-translate-status-100 ai-translate-status-partial')
            .addClass('ai-translate-status-' + state)
            .attr('data-cached', count)
            .text(statusTmpl.replace('%1$s', count).replace('%2$s', total));
    }

    try {
        const pending = sessionStorage.getItem('aiTranslateNotice');
        if (pending) {
            sessionStorage.removeItem('aiTranslateNotice');
            JSON.parse(pending).forEach(function(note) {
                notify(note.message, note.type, true);
            });
        }
    } catch (e) {
        // sessionStorage unavailable: nothing to show
    }

    // Delete Cache Handler
    $(document).on('click', '.ai-translate-delete-cache', function(e) {
        e.preventDefault();
        
        if (!confirm(aiTranslateCacheTable?.strings?.confirm_delete_page || 'Are you sure you want to delete the cache for this page?')) {
            return;
        }
        
        const $button = $(this);
        const postId = $button.data('post-id');
        const nonce = $button.data('nonce');
        const originalText = $button.html();
        const deletingText = aiTranslateCacheTable?.strings?.deleting || 'Deleting...';
        
        $button.prop('disabled', true).html('<span class="dashicons dashicons-update dashicons-spin" style="vertical-align: middle;"></span> ' + deletingText);
        
        if (!ajaxUrl) {
            notify(aiTranslateCacheTable?.strings?.ajaxUrlMissing || 'Error: AJAX URL not found. Please refresh the page and try again.', 'error');
            $button.prop('disabled', false).html(originalText);
            return;
        }
        
        startJob($button, originalText);
        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            data: {
                action: 'ai_translate_delete_cache',
                post_id: postId,
                nonce: nonce
            },
            success: function(response) {
                if (response.success) {
                    // Show success message
                    const $row = $button.closest('tr');
                    $row.css('background-color', '#d4edda');
                    
                    setRowStatus($row, 0);
                    endJob($button, response.data.message, 'success', true);
                } else {
                    const errorMsg = (response.data && response.data.message) ? response.data.message : (response.data ? response.data : (aiTranslateCacheTable?.strings?.unknownError || 'Unknown error'));
                    endJob($button, (aiTranslateCacheTable?.strings?.errorPrefix || 'Error: %s').replace('%s', errorMsg), 'error', false);
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                console.error('AI Translate Delete Cache Error:', {
                    status: textStatus,
                    error: errorThrown,
                    response: jqXHR.responseText
                });
                endJob($button, (aiTranslateCacheTable?.strings?.ajaxError || 'AJAX error: %s').replace('%s', textStatus + ' - ' + errorThrown), 'error', false);
            }
        });
    });
    
    // Warm Cache Handler
    $(document).on('click', '.ai-translate-warm-cache', function(e) {
        e.preventDefault();
        
        const $button = $(this);
        const postId = $button.data('post-id');
        const nonce = $button.data('nonce');
        const originalText = $button.html();
        
        const warmingText = aiTranslateCacheTable?.strings?.warming || 'Warming...';
        
        $button.prop('disabled', true).html('<span class="dashicons dashicons-update dashicons-spin" style="vertical-align: middle;"></span> ' + warmingText);
        
        if (!ajaxUrl) {
            notify(aiTranslateCacheTable?.strings?.ajaxUrlMissing || 'Error: AJAX URL not found. Please refresh the page and try again.', 'error');
            $button.prop('disabled', false).html(originalText);
            return;
        }
        
        // One language per request with several requests in flight at once, like a crawler: a batch
        // that waits for its slowest language leaves most of the time idle, and one request for all
        // languages outlasts PHP's max_execution_time. The first response reports the total.
        const poolSize = 4;
        const totals = { warmed: 0, skipped: 0, errors: [] };
        const spinner = '<span class="dashicons dashicons-update dashicons-spin" style="vertical-align: middle;"></span> ';
        let nextOffset = 0;
        let total = null;
        let done = 0;
        let running = 0;
        let pendingRetries = 0;
        let finished = false;

        function showProgress() {
            if (total === null) {
                return;
            }
            const progressTmpl = aiTranslateCacheTable?.strings?.warmingProgress || 'Warming... %1$s / %2$s';
            $button.html(spinner + progressTmpl.replace('%1$s', Math.min(done, total)).replace('%2$s', total));
        }

        function end(message, type, changed) {
            rememberWarming(postId, false);
            endJob($button, message, type, changed);
        }

        function finish() {
            if (finished) {
                return;
            }
            finished = true;

            const $row = $button.closest('tr');
            $row.css('background-color', totals.errors.length ? '#fff3cd' : '#d4edda');

            const doneTmpl = aiTranslateCacheTable?.strings?.warmDone || 'Cache warmed for %1$s languages (%2$s skipped)';
            let message = doneTmpl.replace('%1$s', totals.warmed).replace('%2$s', totals.skipped);
            if (totals.errors.length) {
                message += '. ' + (aiTranslateCacheTable?.strings?.warmWarnings || 'Warnings:') + ' ' + totals.errors.slice(0, 3).join(', ');
                if (totals.errors.length > 3) {
                    message += ' (+' + (totals.errors.length - 3) + ')';
                }
            }
            setRowStatus($row, totals.warmed + totals.skipped);
            end(message, totals.errors.length ? 'warning' : 'success', true);
        }

        // Start the next language, or finish when none are left and nothing is running.
        function pump() {
            showProgress();
            while (running < poolSize && total !== null && nextOffset < total) {
                request(nextOffset++, 0);
            }
            if (total !== null && nextOffset >= total && running === 0 && pendingRetries === 0) {
                finish();
            }
        }

        function request(offset, attempt) {
            running++;
            $.ajax({
                url: ajaxUrl,
                method: 'POST',
                data: {
                    action: 'ai_translate_warm_cache',
                    post_id: postId,
                    nonce: nonce,
                    offset: offset,
                    limit: 1
                },
                success: function(response) {
                    running--;
                    if (response && response.success && response.data) {
                        const data = response.data;
                        if (total === null) {
                            total = data.total;
                        }
                        totals.warmed += data.warmed || 0;
                        totals.skipped += data.skipped || 0;
                        totals.errors = totals.errors.concat(data.errors || []);
                        done++;
                    } else if (total === null) {
                        // The first request failed (permissions, nonce, no languages): nothing to continue with.
                        const errorMsg = (response && response.data && response.data.message) ? response.data.message : (aiTranslateCacheTable?.strings?.unknownError || 'Unknown error');
                        end((aiTranslateCacheTable?.strings?.errorPrefix || 'Error: %s').replace('%s', errorMsg), 'error', false);
                        return;
                    } else {
                        const errorMsg = (response && response.data && response.data.message) ? response.data.message : (aiTranslateCacheTable?.strings?.unknownError || 'Unknown error');
                        totals.errors.push(errorMsg);
                        done++;
                    }
                    pump();
                },
                error: function(jqXHR, textStatus, errorThrown) {
                    running--;
                    console.error('AI Translate Warm Cache Error:', {
                        status: textStatus,
                        error: errorThrown,
                        response: jqXHR.responseText
                    });
                    // A PHP-FPM reload or a timeout kills one request: retry that language once.
                    if (attempt < 1) {
                        pendingRetries++;
                        setTimeout(function() {
                            pendingRetries--;
                            request(offset, attempt + 1);
                        }, 2000);
                        return;
                    }
                    if (total === null) {
                        end((aiTranslateCacheTable?.strings?.ajaxError || 'AJAX error: %s').replace('%s', textStatus + ' - ' + errorThrown), 'error', false);
                        return;
                    }
                    totals.errors.push((aiTranslateCacheTable?.strings?.ajaxError || 'AJAX error: %s').replace('%s', textStatus + ' - ' + errorThrown));
                    done++;
                    pump();
                }
            });
        }

        // The first request (language 0) reports the total; the pool fills up after it.
        startJob($button, originalText);
        rememberWarming(postId, true);
        nextOffset = 1;
        request(0, 0);
    });
    
    /**
     * Render list of cached URLs for a language.
     *
     * @param {jQuery} $container
     * @param {object} data
     */
    function renderCacheUrlList($container, data) {
        $container.empty();
        const items = Array.isArray(data?.items) ? data.items : [];
        
        if (!items.length) {
            const emptyText = aiTranslateCacheTable?.strings?.empty || 'No cached pages for this language.';
            $container.append($('<p class="cache-url-empty"></p>').text(emptyText));
            return;
        }
        
        if (data.truncated && data.total) {
            const tmpl = aiTranslateCacheTable?.strings?.truncated || 'Showing first %1$s of %2$s entries';
            const msg = tmpl.replace('%1$s', items.length).replace('%2$s', data.total);
            $container.append($('<p class="cache-url-info"></p>').text(msg));
        }
        
        const $list = $('<ul class="cache-url-list"></ul>');
        items.forEach(function(item) {
            const url = item.url || '';
            const title = item.title || url || '';
            const updated = item.updated_at ? new Date(item.updated_at * 1000).toLocaleString() : '';
            const sizeBytes = item.file_size ? parseInt(item.file_size, 10) : 0;
            const sizeMb = sizeBytes > 0 ? (sizeBytes / (1024 * 1024)).toFixed(2) : '';
            const postId = parseInt(item.post_id, 10) || 0;
            
            const $li = $('<li></li>');
            
            // Special handling for info messages (post_id = -2)
            if (postId === -2) {
                $li.addClass('cache-url-info-message');
                $li.append($('<span class="cache-url-meta"></span>').text(title));
            } else {
                const $link = $('<a></a>')
                    .attr('href', url)
                    .attr('target', '_blank')
                    .attr('rel', 'noopener');
                $link.text(title);
                $li.append($link);
                
                const metaParts = [];
                if (updated) {
                    metaParts.push(updated);
                }
                if (sizeMb) {
                    metaParts.push(sizeMb + ' MB');
                }
                if (metaParts.length > 0) {
                    $li.append($('<span class="cache-url-meta"></span>').text(' (' + metaParts.join(' · ') + ')'));
                }
                
                // Add delete button (only if cache_file exists)
                if (item.cache_file) {
                    const $deleteBtn = $('<button></button>')
                        .addClass('button button-small ai-delete-cache-file')
                        .attr('type', 'button')
                        .attr('data-cache-file', item.cache_file)
                        .attr('data-lang', data.language || '')
                        .attr('data-post-id', postId)
                        .text(aiTranslateCacheTable?.strings?.delete_file || 'Delete file');
                    $li.append(' ').append($deleteBtn);
                }
            }
            
            $list.append($li);
        });
        
        $container.append($list);
    }
    
    // Lazy-load cached URLs per language (expandable rows)
    $(document).on('click', '.ai-cache-toggle-urls', function(e) {
        e.preventDefault();
        
        const $button = $(this);
        const lang = $button.data('lang');
        if (!lang) {
            return;
        }
        
        const $details = $('#cache-details-' + lang);
        if ($details.length === 0) {
            return;
        }
        const $content = $details.find('.cache-language-details__content');
        // Bewaar oorspronkelijke label (taalnaam) zodat we de tekst niet vervangen
        if (!$button.data('origLabel')) {
            $button.data('origLabel', $button.text());
        }
        const originalLabel = $button.data('origLabel');
        
        // Toggle when already loaded
        if ($details.data('loaded') === '1') {
            if ($details.is(':visible')) {
                $details.hide();
                $('[data-lang="' + lang + '"].ai-cache-toggle-urls').attr('aria-expanded', 'false');
            } else {
                $details.show();
                $('[data-lang="' + lang + '"].ai-cache-toggle-urls').attr('aria-expanded', 'true');
            }
            return;
        }
        
        // First load
        $button.prop('disabled', true);
        $details.show();
        const loadingText = aiTranslateCacheTable?.strings?.loading || 'Loading cached URLs...';
        $content.empty().append($('<p class="cache-url-loading"></p>').text(loadingText));
        
        if (!ajaxUrl) {
            const errText = aiTranslateCacheTable?.strings?.error || 'Could not load cached URLs. Please try again.';
            $content.empty().append($('<p class="cache-url-error"></p>').text(errText));
            $button.prop('disabled', false);
            $details.data('loaded', '0');
            return;
        }
        
        // Set timeout to prevent hanging
        const ajaxTimeout = setTimeout(function() {
            if ($content.find('.cache-url-loading').length > 0) {
                const timeoutText = aiTranslateCacheTable?.strings?.timeout || 'Request timed out. The site may have many cache files. Please try again or use the rescan function.';
                $content.empty().append($('<p class="cache-url-error"></p>').text(timeoutText));
                $button.prop('disabled', false);
                $details.data('loaded', '0');
                $('[data-lang="' + lang + '"].ai-cache-toggle-urls').attr('aria-expanded', 'false');
            }
        }, 30000); // 30 second timeout
        
        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            timeout: 30000, // 30 second timeout
            data: {
                action: 'ai_translate_get_cache_urls_by_language',
                nonce: aiTranslateCacheTable.listNonce,
                lang_code: lang
            },
            success: function(response) {
                clearTimeout(ajaxTimeout);
                $button.prop('disabled', false);
                if (!response || !response.success || !response.data) {
                    const errText = response?.data?.message || (aiTranslateCacheTable?.strings?.error || 'Could not load cached URLs. Please try again.');
                    $content.empty().append($('<p class="cache-url-error"></p>').text(errText));
                    $details.data('loaded', '0');
                    return;
                }
                
                renderCacheUrlList($content, response.data);
                $details.data('loaded', '1');
                $('[data-lang="' + lang + '"].ai-cache-toggle-urls').attr('aria-expanded', 'true');
            },
            error: function(jqXHR, textStatus, errorThrown) {
                clearTimeout(ajaxTimeout);
                console.error('AI Translate Cache URL list error:', {
                    status: textStatus,
                    error: errorThrown,
                    response: jqXHR.responseText
                });
                
                let errText = aiTranslateCacheTable?.strings?.error || 'Could not load cached URLs. Please try again.';
                if (textStatus === 'timeout') {
                    errText = aiTranslateCacheTable?.strings?.timeout || 'Request timed out. The site may have many cache files. Please try again or use the rescan function.';
                }
                
                $content.empty().append($('<p class="cache-url-error"></p>').text(errText));
                $button.prop('disabled', false);
                $details.data('loaded', '0');
                $('[data-lang="' + lang + '"].ai-cache-toggle-urls').attr('aria-expanded', 'false');
            }
        });
    });
    
    // Table sorting functionality for cache language table
    var currentSort = {
        column: 'language',
        direction: 'asc'
    };
    
    // Initialize: sort by language ascending by default
    function initTableSort() {
        var $table = $('#cache-language-table');
        if ($table.length === 0) {
            return;
        }
        
        // Set initial sort indicator
        $table.find('th.sortable[data-sort="language"]').addClass('sort-asc');
        
        // Sort table by language (ascending) on load
        sortTable('language', 'asc');
    }
    
    // Sort table function
    function sortTable(column, direction) {
        var $table = $('#cache-language-table');
        var $tbody = $table.find('tbody');
        // Sorteer alleen hoofd-rijen (taal) en hang bij re-append de detail-rij er direct onder
        var $rows = $tbody.find('tr.cache-language-row').toArray();
        var sortType = $table.find('th.sortable[data-sort="' + column + '"]').data('sort-type') || 'text';
        
        $rows.sort(function(a, b) {
            var $a = $(a);
            var $b = $(b);
            var valA, valB;
            
            switch(column) {
                case 'language':
                    valA = $a.data('language') || '';
                    valB = $b.data('language') || '';
                    break;
                case 'files':
                    valA = parseInt($a.data('files')) || 0;
                    valB = parseInt($b.data('files')) || 0;
                    break;
                case 'size':
                    valA = parseFloat($a.data('size')) || 0;
                    valB = parseFloat($b.data('size')) || 0;
                    break;
                case 'expired':
                    valA = parseInt($a.data('expired')) || 0;
                    valB = parseInt($b.data('expired')) || 0;
                    break;
                case 'lastupdate':
                    valA = parseInt($a.data('lastupdate')) || 0;
                    valB = parseInt($b.data('lastupdate')) || 0;
                    break;
                default:
                    return 0;
            }
            
            var result = 0;
            if (sortType === 'number' || sortType === 'date') {
                result = valA - valB;
            } else {
                // Text comparison
                if (valA < valB) result = -1;
                else if (valA > valB) result = 1;
                else result = 0;
            }
            
            return direction === 'asc' ? result : -result;
        });
        
        // Re-append sorted rows
        $.each($rows, function(index, row) {
            var $row = $(row);
            var lang = $row.attr('id') ? $row.attr('id').replace('cache-row-', '') : '';
            var $detail = lang ? $('#cache-details-' + lang) : null;
            
            $tbody.append($row);
            if ($detail && $detail.length) {
                $tbody.append($detail);
            }
        });
        
        // Update sort indicators
        $table.find('th.sortable').removeClass('sort-asc sort-desc');
        $table.find('th.sortable[data-sort="' + column + '"]').addClass('sort-' + direction);
        
        currentSort.column = column;
        currentSort.direction = direction;
    }
    
    // Handle column header clicks
    $(document).on('click', '#cache-language-table th.sortable', function(e) {
        // Don't sort if clicking on a child element (like a button or link)
        if ($(e.target).closest('button, a, .ai-cache-toggle-urls').length > 0) {
            return;
        }
        
        e.preventDefault();
        e.stopPropagation();
        
        var $th = $(this);
        var column = $th.data('sort');
        if (!column) {
            return;
        }
        
        var newDirection = 'asc';
        
        // Toggle direction if clicking the same column
        if (currentSort.column === column && currentSort.direction === 'asc') {
            newDirection = 'desc';
        }
        
        sortTable(column, newDirection);
    });
    
    // Handle delete cache file button
    $(document).on('click', '.ai-delete-cache-file', function(e) {
        e.preventDefault();
        e.stopPropagation(); // Prevent event bubbling
        
        const $button = $(this);
        const cacheFile = $button.attr('data-cache-file');
        const lang = $button.attr('data-lang');
        const postId = $button.attr('data-post-id');
        
        if (!cacheFile) {
            return;
        }
        
        // Confirm deletion
        const confirmMsg = aiTranslateCacheTable?.strings?.confirm_delete || 'Are you sure you want to delete this cache file?';
        if (!confirm(confirmMsg)) {
            return;
        }
        
        // Disable button
        $button.prop('disabled', true).text(aiTranslateCacheTable?.strings?.deleting || 'Deleting...');
        
        // Send AJAX request
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'ai_translate_delete_cache_file',
                nonce: aiTranslateCacheTable?.delete_nonce || '',
                cache_file: cacheFile,
                language: lang,
                post_id: postId
            },
            success: function(response) {
                if (response && response.success) {
                    // Remove the list item from the DOM
                    $button.closest('li').fadeOut(300, function() {
                        $(this).remove();
                        
                        // Update count in the table
                        const $detailRow = $button.closest('.cache-language-details');
                        const $mainRow = $detailRow.prev('.cache-language-row');
                        const $countCell = $mainRow.find('td').eq(1); // Cache files column
                        const currentCount = parseInt($countCell.text()) || 0;
                        if (currentCount > 0) {
                            $countCell.text((currentCount - 1) + ' bestanden');
                        }
                    });
                } else {
                    notify(response?.data?.message || (aiTranslateCacheTable?.strings?.delete_error || 'Failed to delete cache file'), 'error');
                    $button.prop('disabled', false).text(aiTranslateCacheTable?.strings?.delete_file || 'Delete file');
                }
            },
            error: function() {
                notify(aiTranslateCacheTable?.strings?.delete_error || 'Failed to delete cache file', 'error');
                $button.prop('disabled', false).text(aiTranslateCacheTable?.strings?.delete_file || 'Delete file');
            }
        });
    });
    
    // Initialize sorting on page load
    initTableSort();
    resumeWarmings();
});

