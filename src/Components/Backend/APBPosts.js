import { useMemo } from 'react';

import Style from '../Common/Style';
import PostsView from '../Common/PostsView';
import Slider from './Layout/Slider';
import Ticker from './Layout/Ticker';
import NoPosts from './NoPosts';
import useFilteredPosts from '../../hooks/useFilteredPosts';
import { getFilter, getQueryAttr, filterForRequest } from '../../utils/filter';
import { withPerPage } from '../../utils/perPage';

const APBPosts = ({ attributes: savedAttributes, id }) => {
	// A negative Posts Per Page (blocks saved before "All" had its own setting) shows all posts, as on the server.
	const attributes = useMemo(() => withPerPage(savedAttributes), [savedAttributes]);

	// wpApiSettings is globally available in the WP admin context
	// The REST root and nonce from wp-api, which the editor script depends on.
	const { root: restRoot = '', nonce: restNonce = '' } = window.wpApiSettings || {};

	// The editor sends the unsaved attributes; the server accepts them from logged-in editors only.
	const attrs = JSON.stringify({
		query: getQueryAttr(attributes),
		filter: filterForRequest(getFilter(attributes))
	});

	const request = useMemo(() => ({
		url: restRoot ? `${restRoot}apb/v1/posts` : '',
		nonce: restNonce,
		attrs
	}), [attrs]);

	const controller = useFilteredPosts({ id, attributes, request, isEditor: true });

	return <>
		<Style attributes={attributes} id={id} />

		<PostsView {...{ controller, attributes, id, Slider, Ticker }} Empty={NoPosts} />
	</>
}
export default APBPosts;
