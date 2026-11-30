import { describe, it } from 'node:test';
import assert from 'node:assert/strict';
import {
    isDedicatedReviewAction,
    normalizeLocale,
    resolveNotificationUrl,
} from '../../resources/js/Utils/NotificationRouteHelper.js';

describe('normalizeLocale', () => {
    it('normalizes Arabic variants to ar and defaults everything else to en', () => {
        assert.equal(normalizeLocale('ar'), 'ar');
        assert.equal(normalizeLocale('ar-AE'), 'ar');
        assert.equal(normalizeLocale('AR'), 'ar');
        assert.equal(normalizeLocale('en'), 'en');
        assert.equal(normalizeLocale('fr'), 'en');
        assert.equal(normalizeLocale(''), 'en');
        assert.equal(normalizeLocale(null), 'en');
        assert.equal(normalizeLocale(undefined), 'en');
    });
});

describe('resolveNotificationUrl', () => {
    const uuid = '11111111-2222-4333-8444-555555555555';

    it('resolves notifications.review with active locale prefix', () => {
        assert.equal(
            resolveNotificationUrl(
                { type: 'navigate', route: 'notifications.review', parameters: { notification: uuid } },
                'en'
            ),
            `/en/notifications/${uuid}`
        );

        assert.equal(
            resolveNotificationUrl(
                { type: 'navigate', route: 'notifications.review', parameters: { notification: uuid } },
                'ar'
            ),
            `/ar/notifications/${uuid}`
        );
    });

    it('resolves fallback dedicated review path from notificationId when action is null', () => {
        assert.equal(
            resolveNotificationUrl(null, 'en', uuid),
            `/en/notifications/${uuid}`
        );
        assert.equal(
            resolveNotificationUrl(null, 'ar', uuid),
            `/ar/notifications/${uuid}`
        );
        assert.equal(resolveNotificationUrl(null, 'en'), null);
    });

    it('resolves whitelisted HealGen routes with locale prefix', () => {
        assert.equal(
            resolveNotificationUrl({ route: 'tests.show', parameters: { patient: 42 } }, 'en'),
            '/en/tests/42'
        );
        assert.equal(resolveNotificationUrl({ route: 'tests.index' }, 'ar'), '/ar/tests');
        assert.equal(
            resolveNotificationUrl({ route: 'inspector.dashboard' }, 'en'),
            '/en/inspector/dashboard'
        );
        assert.equal(
            resolveNotificationUrl({ route: 'supervisor.dashboard' }, 'ar'),
            '/ar/supervisor/dashboard'
        );
    });

    it('rejects unregistered routes, external URLs, protocols, and directory traversal', () => {
        assert.equal(
            resolveNotificationUrl({ route: 'quotations.show', parameters: { quotation: 1 } }, 'en'),
            null
        );
        assert.equal(
            resolveNotificationUrl({ route: 'https://evil.example.com' }, 'en'),
            null
        );
        assert.equal(
            resolveNotificationUrl({ route: 'javascript:alert(1)' }, 'en'),
            null
        );
        assert.equal(
            resolveNotificationUrl({ route: '//evil.example.com/path' }, 'en'),
            null
        );
        assert.equal(
            resolveNotificationUrl({ route: 'tests.show', parameters: { patient: '../admin' } }, 'en'),
            null
        );
        assert.equal(
            resolveNotificationUrl({ route: 'notifications.review', parameters: { notification: 'a/b' } }, 'en'),
            null
        );
    });
});

describe('isDedicatedReviewAction', () => {
    it('identifies notifications.review and null actions as dedicated review navigation', () => {
        assert.equal(isDedicatedReviewAction({ route: 'notifications.review' }), true);
        assert.equal(isDedicatedReviewAction(null), true);
        assert.equal(isDedicatedReviewAction({ route: 'tests.index' }), false);
    });
});
