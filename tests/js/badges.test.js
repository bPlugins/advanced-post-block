/**
 * Status badges are decided in the browser (src/utils/badges.js), for the editor and the front end
 * alike. These cases hold in the free plugin and in Pro.
 */
// data.js pulls in SVG shapes Jest cannot parse; the badges only need the class prefix
jest.mock('../../src/utils/data', () => ({ prefix: 'apb' }));

import { getBadges, getBadgeSettings, badgeClass, BADGE_TYPES } from '../../src/utils/badges';

const DAY = 24 * 60 * 60 * 1000;
const NOW = Date.parse('2026-12-08T12:00:00Z');
const daysAgo = n => new Date(NOW - n * DAY).toISOString().replace('T', ' ').slice(0, 19);
const on = (extra = {}) => ({ badges: { enabled: true, ...extra } });

describe('getBadges', () => {
	it('shows nothing while badges are off', () => {
		expect(getBadges({ isSticky: true, dateGMT: daysAgo(1) }, { badges: { enabled: false } }, NOW)).toEqual([]);
		expect(getBadges({ isSticky: true }, {}, NOW)).toEqual([]);
		expect(getBadges(null, on(), NOW)).toEqual([]);
	});

	it('marks a sticky post Featured, before New', () => {
		const types = getBadges({ isSticky: true, dateGMT: daysAgo(1) }, on(), NOW).map(b => b.type);
		expect(types.slice(0, 2)).toEqual(['sticky', 'new']);
	});

	it('marks a post New only within the set number of days', () => {
		expect(getBadges({ dateGMT: daysAgo(6) }, on(), NOW).map(b => b.type)).toContain('new');
		expect(getBadges({ dateGMT: daysAgo(8) }, on(), NOW).map(b => b.type)).not.toContain('new');
		expect(getBadges({ dateGMT: daysAgo(8) }, on({ new: { enabled: true, days: 10 } }), NOW).map(b => b.type)).toContain('new');
	});

	it('falls back to the local date when a post has no GMT date', () => {
		expect(getBadges({ dateGMT: '0000-00-00 00:00:00', rawDate: daysAgo(1) }, on(), NOW).map(b => b.type)).toContain('new');
	});

	it('uses a custom label, and the translated default for an empty one', () => {
		const [featured] = getBadges({ isSticky: true }, on({ sticky: { enabled: true, label: '  Top pick ' } }), NOW);
		expect(featured.label).toBe('Top pick');
		expect(getBadges({ isSticky: true }, on(), NOW)[0].label).toBe('Featured');
	});

	it('keeps the most important badges when a post earns more than allowed', () => {
		const badges = getBadges({ isSticky: true, dateGMT: daysAgo(1) }, on({ max: 1 }), NOW);
		expect(badges.map(b => b.type)).toEqual(['sticky']);
	});
});

describe('getBadgeSettings', () => {
	it('fills in defaults and never allows fewer than one day', () => {
		expect(getBadgeSettings({}, 'new').days).toBe(7);
		expect(getBadgeSettings({ new: { days: '0' } }, 'new').days).toBe(7);
		expect(getBadgeSettings({ new: { days: -3 } }, 'new').days).toBe(1);
		expect(getBadgeSettings({ new: { days: '14' } }, 'new').days).toBe(14);
	});
});

describe('badgeClass', () => {
	it('builds the camelCase class with the plugin prefix', () => {
		expect(badgeClass('new')).toBe('apbBadgeNew');
		expect(BADGE_TYPES.slice(0, 2)).toEqual(['sticky', 'new']);
	});
});
