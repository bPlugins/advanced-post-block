import Article from './Style/Article';
import Content from './Style/Content';
import FeatureImage from './Style/FeatureImage';
import Badges from './Style/Badges';
import SliderOptions from './Style/SliderOptions';
import AccordionOptions from './Style/AccordionOptions';
import Title from './Style/Title';
import MetaData from './Style/MetaData';
import Excerpt from './Style/Excerpt';
import ReadMore from './Style/ReadMore';
import FilterOptions from './Style/FilterOptions';

const Style = (props) => {
	const { attributes } = props;
	const { layout } = attributes;

	const isNewsTicker = 'newsTicker' === layout;
	const isAccordion = 'accordion' === layout;

	return <>
		<Article {...props} />

		<Content {...props} />

		{!isNewsTicker && !isAccordion && <FeatureImage {...props} />}

		{!isNewsTicker && <Badges {...props} />}

		<SliderOptions {...props} />

		<AccordionOptions {...props} />

		<Title {...props} />

		{!isNewsTicker && <MetaData {...props} />}

		{!isNewsTicker && <Excerpt {...props} />}

		{!isNewsTicker && <ReadMore {...props} />}

		<FilterOptions {...props} />
	</>
}
export default Style;