import { useMemo } from 'react';

import Style from '../Common/Style';
import PostsView from '../Common/PostsView';
import Slider from '../Common/Layout/Slider';
import Ticker from './Layout/Ticker';
import useFilteredPosts from '../../hooks/useFilteredPosts';

const APBPosts = ({ nonce, attributes, id, request = {} }) => {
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
