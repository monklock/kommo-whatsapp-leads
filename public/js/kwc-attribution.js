/**
 * Capture the first entry and first/last marked campaign visits on cached pages.
 */
(() => {
    'use strict';

    const cookieNames = ['kwc_entry', 'kwc_first_campaign', 'kwc_last_campaign'];
    const utmKeys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id'];
    const clickKeys = ['gclid', 'gbraid', 'wbraid'];
    const maxAge = 90 * 24 * 60 * 60;
    const secure = location.protocol === 'https:' ? '; Secure' : '';
    let captured = false;

    /** @param {string} name Cookie name. */
    function readCookie(name) {
        const prefix = `${name}=`;
        const item = document.cookie.split(';').map(value => value.trim()).find(value => value.startsWith(prefix));
        if (!item) {
            return null;
        }
        try {
            const value = JSON.parse(decodeURIComponent(item.slice(prefix.length)));
            return value && typeof value === 'object' && !Array.isArray(value) ? value : null;
        } catch {
            return null;
        }
    }

    /**
     * Bound cookie contents below the per-cookie browser limit.
     * @param {string} name Cookie name.
     * @param {object} value Attribution object.
     */
    function writeCookie(name, value) {
        const encoded = encodeURIComponent(JSON.stringify(value));
        if (encoded.length <= 3800) {
            document.cookie = `${name}=${encoded}; Max-Age=${maxAge}; Path=/; SameSite=Lax${secure}`;
        }
    }

    /**
     * Fit text within a URL-encoded storage budget without breaking Unicode.
     * @param {string} value Input text.
     * @param {number} limit Encoded size limit.
     */
    function boundedText(value, limit) {
        let text = '';
        let size = 0;
        for (const character of value) {
            const bytes = encodeURIComponent(JSON.stringify(character)).length - 6;
            if (size + bytes > limit) {
                break;
            }
            text += character;
            size += bytes;
        }
        return text;
    }

    /** @returns {string} External referrer without query, fragment or credentials. */
    function externalReferrer() {
        try {
            const referrer = new URL(document.referrer);
            if (!['http:', 'https:'].includes(referrer.protocol) || referrer.hostname === location.hostname) {
                return '';
            }
            return boundedText(referrer.origin + referrer.pathname, 500);
        } catch {
            return '';
        }
    }

    /** @returns {object|null} Campaign details for a URL explicitly marked for tracking. */
    function campaignFromUrl() {
        const params = new URLSearchParams(location.search);
        const campaign = {};
        for (const key of utmKeys) {
            const value = (params.get(key) || '').trim();
            if (value) {
                campaign[key] = boundedText(value, 220);
            }
        }
        for (const key of clickKeys) {
            const value = params.get(key) || '';
            if (/^[A-Za-z0-9._~-]{1,255}$/.test(value)) {
                campaign[key] = value;
            }
        }
        if (!Object.keys(campaign).length) {
            return null;
        }
        return Object.assign(campaign, {
            captured_at: new Date().toISOString().slice(0, 19).replace('T', ' '),
            landing_path: boundedText(location.pathname, 500),
            referrer: externalReferrer()
        });
    }

    /** Capture only after any configured consent mechanism allows marketing. */
    function capture() {
        if (window.waitfor_consent_hook && typeof window.wp_consent_type === 'undefined') {
            return;
        }
        if (typeof window.wp_has_consent === 'function' && !window.wp_has_consent('marketing')) {
            for (const name of cookieNames) {
                document.cookie = `${name}=; Max-Age=0; Path=/; SameSite=Lax${secure}`;
            }
            captured = false;
            return;
        }
        if (captured) {
            return;
        }
        captured = true;

        const campaign = campaignFromUrl();
        if (!readCookie('kwc_entry')) {
            writeCookie('kwc_entry', {
                landing_path: boundedText(location.pathname, 500),
                referrer: externalReferrer()
            });
        }
        if (!campaign) {
            return;
        }
        if (!readCookie('kwc_first_campaign')) {
            writeCookie('kwc_first_campaign', readCookie('kwc_last_campaign') || campaign);
        }
        writeCookie('kwc_last_campaign', campaign);
    }

    document.addEventListener('wp_consent_type_defined', capture);
    document.addEventListener('wp_listen_for_consent_change', capture);
    capture();
})();
