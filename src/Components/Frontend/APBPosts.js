import { useMemo } from 'react';

import Style from '../Common/Style';
import PostsView from '../Common/PostsView';
import Slider from '../Common/Layout/Slider';
import Ticker from './Layout/Ticker';
import useFilteredPosts from '../../hooks/useFilteredPosts';
import { withPerPage } from '../../utils/perPage';

const APBPosts = ({ nonce, attributes: savedAttributes, id, request = {} }) => {
	// render.php already sends them this way; a page cached before that may not.
	const attributes = useMemo(() => withPerPage(savedAttributes), [savedAttributes]);

	// The old admin-ajax action takes the same signed query, for the rare site where the REST
	// API is blocked. A page cached before the query was signed has nothing to send.
	const legacy = useMemo(() => request.query && request.sig ? { nonce, query: request.query, sig: request.sig } : null, [nonce, request.query, request.sig]);

	const controller = useFilteredPosts({ id, attributes, request, initialFacets: request.facets, legacy });

	return <>
		<Style attributes={attributes} id={id} />

		<PostsView {...{ controller, attributes, id, Slider, Ticker }} />
	</>
}
export default APBPosts;
