/**
 * Webpack pre-loader for bpl-tools' GlobalColors/Panel.js.
 *
 * The colour panel's upgrade note says custom colors are part of the Pro plugin, but in the free
 * plugin every colour role can be set to any colour. This rewrites the note to name only what Pro
 * adds (ready-made and saved palettes), for this plugin's bundles only: bpl-tools itself, and every
 * other plugin built from it, keeps its text.
 *
 * It runs before babel, so bpl-tools' text-domain step gives the new string this plugin's domain
 * and makepot extracts it in place of the old one.
 *
 * It throws when the old text is missing, so a change in bpl-tools can't bring a different note
 * back unnoticed.
 */
const FROM = "'Ready-made palettes, saved palettes and custom colors are part of the Pro plugin.'";
const TO = "'Ready-made and saved palettes are part of the Pro plugin.'";

module.exports = function globalColorsNoteLoader(source) {
	if (!source.includes(`__(${FROM})`)) {
		throw new Error(`global-colors-note-loader: no \`__(${FROM})\` in ${this.resourcePath}; update the loader for the new bpl-tools panel`);
	}

	return source.split(`__(${FROM})`).join(`__(${TO})`);
};
