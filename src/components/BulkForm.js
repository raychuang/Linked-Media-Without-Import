import { useState } from '@wordpress/element';
import { Button, TextareaControl, Spinner, Notice } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';

const BulkForm = () => {
    const [urls, setUrls] = useState('');
    const [isLoading, setIsLoading] = useState(false);
    const [notices, setNotices] = useState([]);

    const removeNotice = (id) => {
        setNotices(prevNotices => prevNotices.filter(notice => notice.id !== id));
    };

    const addNotice = (message, type = 'success') => {
        const id = Date.now();
        setNotices(prevNotices => [...prevNotices, { id, message, type }]);

        if (type !== 'success') {
            setTimeout(() => {
                removeNotice(id);
            }, 5000);
        }
    };

    const validateUrl = (url) => {
        return new Promise((resolve) => {
            const img = new window.Image();
            img.onload = () => resolve({ url, status: 'fulfilled' });
            img.onerror = () => resolve({ url, status: 'rejected', reason: 'Invalid or inaccessible URL' });
            img.src = url;
        });
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setIsLoading(true);
        setNotices([]);

        const urlArray = urls.split('\n').filter(url => url.trim() !== '');

        if (urlArray.length === 0) {
            addNotice(__('Please enter at least one URL.', 'linked-media-without-import'), 'error');
            setIsLoading(false);
            return;
        }

        const validationResults = await Promise.all(urlArray.map(validateUrl));

        const validUrls = [];
        validationResults.forEach(result => {
            if (result.status === 'fulfilled') {
                validUrls.push(result.url);
            } else {
                addNotice(`${__('Error for', 'linked-media-without-import')} ${result.url}: ${result.reason}`, 'error', result.url);
            }
        });

        if (validUrls.length === 0) {
            addNotice(__('No valid URLs to process.', 'linked-media-without-import'), 'error');
            setIsLoading(false);
            return;
        }

        try {
            const response = await apiFetch({
                path: '/lmwi/v1/add-media',
                method: 'POST',
                data: { urls: validUrls },
            });

            if (response.success) {
                const count = response.attachments.length;
                addNotice(
                    sprintf(
                        /* translators: %d: number of media items */
                        _n(
                            '%d media item added successfully.',
                            '%d media items added successfully.',
                            count,
                            'linked-media-without-import'
                        ),
                        count
                    ),
                    'success'
                );
                setUrls('');
                // Refresh the media library view if possible
                if (wp.media && wp.media.frame) {
                    wp.media.frame.content.get().collection.props.set({ignore: (+ new Date())});
                }
            } else {
                response.errors.forEach(error => {
                    addNotice(`${__('Error for', 'linked-media-without-import')} ${error.url}: ${error.message}`, 'error', error.url);
                });
            }
        } catch (error) {
            addNotice(error.message || __('An unknown error occurred.', 'linked-media-without-import'), 'error');
        } finally {
            setIsLoading(false);
        }
    };

    return (
        <form onSubmit={handleSubmit} className="lmwi-bulk-form">
            <div className="lmwi-notices">
                {notices.map((notice) => (
                    <Notice
                        key={notice.id}
                        status={notice.type}
                        isDismissible={true}
                        onRemove={() => removeNotice(notice.id)}
                    >
                        {notice.message}
                    </Notice>
                ))}
            </div>
            <TextareaControl
                label={__("Image URLs", "linked-media-without-import")}
                help={__('Enter one URL per line.', 'linked-media-without-import')}
                value={urls}
                onChange={(value) => setUrls(value)}
                rows="10"
                disabled={isLoading}
            />
            <div className="lmwi-form-actions">
                <Button
                    className="button button-primary"
                    type="submit"
                    disabled={isLoading}
                >
                    {isLoading ? <Spinner /> : __('Add Media', 'linked-media-without-import')}
                </Button>
            </div>
        </form>
    );
};

export default BulkForm;