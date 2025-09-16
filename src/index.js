import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { MediaPlaceholder } from '@wordpress/block-editor';
import { Button, TextControl, Notice } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { image as icon } from '@wordpress/icons';

const enhanceImageBlockPlaceholder = createHigherOrderComponent((BlockEdit) => {
    return (props) => {
        const { name, attributes, setAttributes } = props;
        const { id, url } = attributes;

        if (name !== 'core/image' || id || url) {
            return <BlockEdit {...props} />;
        }

        const [externalUrl, setExternalUrl] = useState('');
        const [isLoading, setIsLoading] = useState(false);
        const [error, setError] = useState('');

        const handleAddFromExternalUrl = () => {
            if (!externalUrl) return;
            setIsLoading(true);
            setError('');

            // Frontend validation first for quick feedback
            const img = new window.Image();
            img.onload = () => {
                // Image is accessible from the browser, now call the backend to create the attachment.
                apiFetch({
                    path: '/lmwi/v1/add-media',
                    method: 'POST',
                    data: { urls: [externalUrl] },
                })
                .then((response) => {
                    const attachment = response.attachments?.[0];
                    if (attachment?.id) {
                        setAttributes({
                            id: attachment.id,
                            url: attachment.url,
                            alt: attachment?.alt || '',
                        });
                    } else {
                        const errorMessage = response.errors?.[0]?.message || __('Failed to create linked media. Please check the URL and server permissions.', 'linked-media-without-import');
                        setError(errorMessage);
                    }
                })
                .catch((err) => {
                    setError(err.message || __('An unknown error occurred during the API request.', 'linked-media-without-import'));
                })
                .finally(() => {
                    setIsLoading(false);
                });
            };

            img.onerror = () => {
                // This can happen due to 404, server error, or CORS policy.
                setError(__('Could not load the image from the URL. It may be invalid, or the remote server may be preventing access (CORS policy).', 'linked-media-without-import'));
                setIsLoading(false);
            };

            img.src = externalUrl;
        };

        return (
            <MediaPlaceholder
                icon={icon}
                labels={{
                    title: __('Linked Image', 'linked-media-without-import'),
                    instructions: __('Upload an image, pick one from your media library, or add a linked image from a URL.', 'linked-media-without-import'),
                }}
                onSelect={(media) => setAttributes({ id: media.id, url: media.url, alt: media.alt })}
                onSelectURL={false}
                accept="image/*"
                allowedTypes={['image']}
                {...props}
            >
                <div style={{ marginTop: '16px', width: '100%' }}>
                    <TextControl
                        label={__('Or add from URL as Linked Media', 'linked-media-without-import')}
                        value={externalUrl}
                        onChange={setExternalUrl}
                        placeholder="https://..."
                    />
                    <Button
                        primary
                        onClick={handleAddFromExternalUrl}
                        isBusy={isLoading}
                        disabled={!externalUrl || isLoading}
                    >
                        {__('Add Linked Media', 'linked-media-without-import')}
                    </Button>
                    {error && <Notice status="error" isDismissible={false}>{error}</Notice>}
                </div>
            </MediaPlaceholder>
        );
    };
}, 'enhanceImageBlockPlaceholder');

// 4. 应用过滤器
addFilter(
    'editor.BlockEdit',
    'lmwi/enhance-image-block-placeholder',
    enhanceImageBlockPlaceholder
);