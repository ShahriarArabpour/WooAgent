( function ( $ ) {
	'use strict';

	function renderPreview( container, attachments ) {
		container.empty();

		if ( ! attachments.length ) {
			container.append(
				$( '<p />', {
					class: 'wpdcp-empty-state',
					text: 'No images selected yet.',
				} )
			);
			return;
		}

		attachments.forEach( function ( attachment ) {
			var thumbUrl = attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url;
			var thumb = $( '<div />', { class: 'wpdcp-image-thumb' } );

			thumb.append(
				$( '<img />', {
					src: thumbUrl,
					alt: attachment.alt || attachment.filename || '',
				} )
			);

			container.append( thumb );
		} );
	}

	$( function () {
		var frame = null;

		$( document ).on( 'click', '.js-wpdcp-select-images', function ( event ) {
			var button = $( event.currentTarget );
			var wrapper = button.closest( 'td' );
			var field = wrapper.find( '#wpdcp-image-ids' );
			var preview = wrapper.find( '.js-wpdcp-image-preview' );
			var clearButton = wrapper.find( '.js-wpdcp-clear-images' );

			event.preventDefault();

			if ( frame ) {
				frame.open();
				return;
			}

			frame = wp.media( {
				title: wpdcpAdmin.frameTitle,
				button: {
					text: wpdcpAdmin.frameButton,
				},
				multiple: true,
			} );

			frame.on( 'select', function () {
				var attachments = frame.state().get( 'selection' ).toJSON();
				var ids = attachments.map( function ( attachment ) {
					return attachment.id;
				} );

				field.val( ids.join( ',' ) );
				clearButton.removeClass( 'is-hidden' );
				renderPreview( preview, attachments );
			} );

			frame.open();
		} );

		$( document ).on( 'click', '.js-wpdcp-clear-images', function ( event ) {
			var button = $( event.currentTarget );
			var wrapper = button.closest( 'td' );
			var field = wrapper.find( '#wpdcp-image-ids' );
			var preview = wrapper.find( '.js-wpdcp-image-preview' );

			event.preventDefault();

			field.val( '' );
			button.addClass( 'is-hidden' );
			renderPreview( preview, [] );
		} );
	} );
}( jQuery ) );
