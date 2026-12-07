import { useState, useEffect, useMemo, useRef } from 'react';
import { __ } from '@wordpress/i18n';
import { FormTokenField } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { useDebounce } from '@wordpress/compose';
import { decodeEntities } from '@wordpress/html-entities';

const CORE_PATHS = { post: '/wp/v2/posts', page: '/wp/v2/pages' };

const toIds = value => [...new Set((value || []).map(id => parseInt(id)).filter(id => id > 0))];

const toTitle = post => decodeEntities((post?.title?.rendered || '').replace(/<[^>]+>/g, '')).trim() || __('(no title)', 'advanced-post-block');

// A token carries the id, so two posts with the same title stay apart and no lookup is needed to
// read it back: "Hello world (#12)". A post whose title is not known (yet) is "#12".
const toToken = (id, titles) => titles[id] ? `${titles[id]} (#${id})` : `#${id}`;
const toId = token => {
	const match = String(token?.value ?? token).trim().match(/^#?(\d+)$|\(#(\d+)\)$/);

	return match ? parseInt(match[1] || match[2]) : 0;
};

/**
 * Pick posts by title: search, or choose from the list of latest posts. Typing or pasting ids
 * ("23,45,16") still works. The value is the same array of post ids the old text field saved.
 *
 * @param {Object}          props
 * @param {string|Element}  props.label
 * @param {number[]}        props.value    Post ids.
 * @param {Function}        props.onChange Receives the post ids.
 * @param {string}          props.postType The post type to search in.
 */
const PostTokenField = ({ label, value, onChange, postType = 'post', ...props }) => {
	// Read from the list the Post Type select already loads, so nothing extra is requested. Posts and
	// pages do not wait for it. Empty for a post type that is not in the REST API: ids can still be typed.
	const restPath = useSelect(select => {
		const type = select('core').getPostTypes({ per_page: -1 })?.find(({ slug }) => slug === postType);

		return type ? `/${type.rest_namespace || 'wp/v2'}/${type.rest_base || postType}` : CORE_PATHS[postType] || '';
	}, [postType]);

	const ids = useMemo(() => toIds(value), [value]);
	const [titles, setTitles] = useState({}); // Every post seen so far: id → title.
	const [found, setFound] = useState([]); // The ids offered in the list.
	const lastRequest = useRef(0);
	const asked = useRef(new Set());

	const fetchPosts = query => apiFetch({ path: addQueryArgs(restPath, { per_page: 20, _fields: 'id,title', ...query }) });
	const remember = posts => setTitles(prev => ({ ...prev, ...Object.fromEntries(posts.map(post => [post.id, toTitle(post)])) }));

	// The latest posts without a search; otherwise posts whose title matches, plus the post with that id.
	const search = (text = '') => {
		if (!restPath) {
			return;
		}
		const request = ++lastRequest.current;
		const term = text.trim();
		const id = toId(term);

		Promise.all([
			fetchPosts(term ? { search: term, search_columns: ['post_title'], orderby: 'relevance' } : {}),
			id ? fetchPosts({ include: [id] }).catch(() => []) : []
		]).then(([byTitle, byId]) => {
			// A slower, older answer must not replace a newer one.
			if (request !== lastRequest.current) {
				return;
			}
			const posts = [...byId, ...byTitle.filter(post => post.id !== id)];
			remember(posts);
			setFound(posts.map(post => post.id));
		}).catch(() => { });
	};
	const debouncedSearch = useDebounce(search, 400);

	useEffect(() => {
		setFound([]);
		search();
	}, [restPath]);

	// Titles of the chosen posts. An id of another post type or a deleted post stays "#12".
	useEffect(() => {
		const missing = ids.filter(id => !titles[id] && !asked.current.has(`${restPath}:${id}`));
		if (!restPath || !missing.length) {
			return;
		}
		missing.forEach(id => asked.current.add(`${restPath}:${id}`));
		fetchPosts({ include: missing, per_page: 100 }).then(remember).catch(() => { });
	}, [restPath, ids]);

	return <FormTokenField
		__next40pxDefaultSize
		__nextHasNoMarginBottom
		label={label}
		// A long title is cut short in its token: the title attribute shows all of it, with the id.
		value={ids.map(id => ({ value: toToken(id, titles), title: toToken(id, titles) }))}
		suggestions={found.map(id => toToken(id, titles))}
		onInputChange={debouncedSearch}
		onChange={tokens => onChange(toIds(tokens.map(toId)))}
		__experimentalValidateInput={token => toId(token) > 0}
		__experimentalExpandOnFocus
		__experimentalShowHowTo={false}
		placeholder={ids.length ? '' : __('Search by title…', 'advanced-post-block')}
		messages={{
			added: __('Added', 'advanced-post-block'),
			removed: __('Removed', 'advanced-post-block'),
			remove: __('Remove', 'advanced-post-block'),
			__experimentalInvalid: __('Choose a post from the list or enter a post ID', 'advanced-post-block')
		}}
		{...props}
	/>;
};
export default PostTokenField;
