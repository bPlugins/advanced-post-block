import { __ } from '@wordpress/i18n';

import { prefix } from './data';
import { safeUrl } from './functions';

/**
 * Status badges on a post card: Featured and New.
 *
 * The server only sends facts about each post (isSticky, dates). Which badges a post earns is
 * decided here, in the browser, for the editor and the frontend alike, so "New" stays right on a
 * cached page.
 *
 * Saved in the `badges` attribute. A badge with an empty label uses its translated default.
 */
const DAY = 24 * 60 * 60 * 1000;

// Also the priority: a post that earns more badges than `max` keeps the first ones.
export const BADGE_TYPES = ['sticky', 'new'];
export const BADGE_POSITIONS = ['topLeft', 'topRight', 'bottomLeft', 'bottomRight'];
export const MAX_BADGES = 2;

export const badgeDefaults = {
	sticky: { enabled: true, label: '' },
	new: { enabled: true, label: '', days: 7 }
};

export const badgeLabel = type => ({
	sticky: __('Featured', 'advanced-post-block'),
	new: __('New', 'advanced-post-block')
})[type] || '';

// The class of one kind of badge: apbBadgeNew.
export const badgeClass = type => `${prefix}Badge${type.charAt(0).toUpperCase()}${type.slice(1)}`;

// One badge's settings with its defaults filled in and its numbers made usable.
export const getBadgeSettings = (badges, type) => {
	const defaults = badgeDefaults[type] || {};
	const settings = { ...defaults, ...(badges?.[type] || {}) };

	if ('days' in defaults) {
		settings.days = Math.max(1, parseInt(settings.days) || defaults.days);
	}

	return settings;
};

// "2026-11-30 08:15:00" in GMT. A post that was never published has no GMT date, so its local one is used.
const toTime = (gmt, local) => {
	const time = Date.parse(`${String(gmt || '').trim().replace(' ', 'T')}Z`);

	return time > 0 ? time : (Date.parse(String(local || '').trim().replace(' ', 'T')) || 0);
};

/**
 * Whether the card shows its feature image. With one, the badges sit on the image; without, above the title.
 *
 * @param {Object} post       Post from the server.
 * @param {Object} attributes Block attributes.
 * @returns {boolean}
 */
export const showsImage = (post, attributes) => Boolean(attributes?.isFImg && (safeUrl(post?.thumbnail?.url) || safeUrl(attributes?.image?.defaultImage)));

/**
 * The badges a post earns, most important first, cut to the number allowed per post.
 *
 * @param {Object} post       Post from the server.
 * @param {Object} attributes Block attributes.
 * @param {number} now        The current time in milliseconds.
 * @returns {Array} [{ key, type, label, className }]
 */
export const getBadges = (post, attributes, now = Date.now()) => {
	const badges = attributes?.badges;

	if (!badges?.enabled || !post) {
		return [];
	}

	const found = [];
	const add = (type, label) => found.push({ key: type, type, label, className: badgeClass(type) });
	const settings = Object.fromEntries(BADGE_TYPES.map(type => [type, getBadgeSettings(badges, type)]));
	const labelOf = type => String(settings[type].label || '').trim() || badgeLabel(type);

	const published = toTime(post.dateGMT, post.rawDate);

	if (settings.sticky.enabled && post.isSticky) {
		add('sticky', labelOf('sticky'));
	}

	if (settings.new.enabled && published > 0 && now - published <= settings.new.days * DAY) {
		add('new', labelOf('new'));
	}

	const max = Math.min(MAX_BADGES, Math.max(1, parseInt(badges.max) || 2));

	return found.slice(0, max);
};
