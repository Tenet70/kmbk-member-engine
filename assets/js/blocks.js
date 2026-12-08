/**
 * Zero-build Native Gutenberg Blocks for MemberCraft.
 *
 * Registers:
 *  - membercraft/pricing-table
 *  - membercraft/restricted-content
 */
(function (blocks, element, blockEditor, components, i18n) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var InspectorControls = blockEditor.InspectorControls;
	var InnerBlocks = blockEditor.InnerBlocks;
	var PanelBody = components.PanelBody;
	var RangeControl = components.RangeControl;
	var TextControl = components.TextControl;
	var TextareaControl = components.TextareaControl;

	// 1. Pricing Table Block.
	blocks.registerBlockType('membercraft/pricing-table', {
		title: __('MemberCraft Pricing Table', 'membercraft'),
		description: __('Display your active free and paid membership plans.', 'membercraft'),
		icon: 'groups',
		category: 'widgets',
		attributes: {
			columns: { type: 'number', default: 3 },
			buttonText: { type: 'string', default: 'Join Now' }
		},
		edit: function (props) {
			var attrs = props.attributes;
			var plans = (window.MemberCraftBlocks && window.MemberCraftBlocks.plans) || [];
			var iconUrl = (window.MemberCraftBlocks && window.MemberCraftBlocks.iconUrl) || '';

			return el(
				element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('Pricing Table Settings', 'membercraft'), initialOpen: true },
						el(RangeControl, {
							label: __('Columns', 'membercraft'),
							value: attrs.columns,
							min: 1,
							max: 4,
							onChange: function (val) { props.setAttributes({ columns: val }); }
						}),
						el(TextControl, {
							label: __('Join Button Label', 'membercraft'),
							value: attrs.buttonText,
							onChange: function (val) { props.setAttributes({ buttonText: val }); }
						})
					)
				),
				el(
					'div',
					{
						style: {
							border: '1px solid #d1d5db',
							borderRadius: '10px',
							padding: '20px',
							background: '#f9fafb',
							textAlign: 'center'
						}
					},
					iconUrl ? el('img', {
						src: iconUrl,
						alt: 'MemberCraft',
						style: { width: '128px', height: '128px', borderRadius: '20px', display: 'block', margin: '0 auto 12px' }
					}) : null,
					el('strong', null, __('MemberCraft Pricing Table', 'membercraft')),
					el(
						'p',
						{ style: { color: '#6b7280', margin: '8px 0 0' } },
						plans.length
							? plans.map(function (p) { return p.name + ' (' + p.price + ')'; }).join(' • ')
							: __('No active plans yet — create plans under MemberCraft → Plans.', 'membercraft')
					)
				)
			);
		},
		save: function () {
			return null;
		}
	});

	// 2. Restricted Content Container Block (InnerBlocks).
	blocks.registerBlockType('membercraft/restricted-content', {
		title: __('MemberCraft Restricted Content', 'membercraft'),
		description: __('Restrict any nested blocks inside this container to active members.', 'membercraft'),
		icon: 'lock',
		category: 'widgets',
		attributes: {
			planSlugs: { type: 'string', default: '' },
			heading: { type: 'string', default: '' },
			message: { type: 'string', default: '' }
		},
		edit: function (props) {
			var attrs = props.attributes;
			var iconUrl = (window.MemberCraftBlocks && window.MemberCraftBlocks.iconUrl) || '';
			return el(
				element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('Access Restriction Rules', 'membercraft'), initialOpen: true },
						el(TextControl, {
							label: __('Required Plan Slugs (comma-separated)', 'membercraft'),
							help: __('Leave blank to allow any active member.', 'membercraft'),
							value: attrs.planSlugs,
							onChange: function (val) { props.setAttributes({ planSlugs: val }); }
						}),
						el(TextControl, {
							label: __('Custom Paywall Heading (optional)', 'membercraft'),
							value: attrs.heading,
							onChange: function (val) { props.setAttributes({ heading: val }); }
						}),
						el(TextareaControl, {
							label: __('Custom Paywall Message (optional)', 'membercraft'),
							value: attrs.message,
							onChange: function (val) { props.setAttributes({ message: val }); }
						})
					)
				),
				el(
					'div',
					{
						style: {
							border: '2px dashed #4f46e5',
							borderRadius: '10px',
							padding: '16px',
							background: 'rgba(79,70,229,0.03)'
						}
					},
					el(
						'div',
						{ style: { display: 'flex', alignItems: 'center', gap: '8px', fontSize: '12px', fontWeight: 700, color: '#4f46e5', marginBottom: '10px' } },
						iconUrl ? el('img', { src: iconUrl, alt: 'MemberCraft', style: { width: '36px', height: '36px', borderRadius: '8px' } }) : null,
						attrs.planSlugs
							? __('Members-Only Block (Plans: ', 'membercraft') + attrs.planSlugs + ')'
							: __('Members-Only Block (Any Active Member)', 'membercraft')
					),
					el(InnerBlocks, null)
				)
			);
		},
		save: function () {
			return el(InnerBlocks.Content, null);
		}
	});
})(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n
);
