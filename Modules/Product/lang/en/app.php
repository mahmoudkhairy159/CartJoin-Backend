<?php

declare(strict_types=1);

return [

    'review' => [
        'saved' => 'The product review was recorded.',
        'import_result' => 'Product import progress and row corrections.',
        'content_changed' => 'Material catalog content changed. This draft needs a new explicit review before publication.',
        'published_content_updated' => 'An authorized publisher updated the public catalog content. This receipt records the reviewed content after the change.',
        'archived' => 'The product was archived; its review receipts and purchase history are retained.',
        'unpublished' => 'An authorized publisher withdrew the offer. Earlier review receipts remain available; a new publication needs a current review.',
        'actions' => ['submitted' => 'Submitted for review', 'approved' => 'Approved for publication', 'rejected' => 'Returned for correction', 'invalidated' => 'Previous review invalidated'],
        'actors' => ['platform' => 'Platform team', 'tenant' => 'Store team', 'vendor' => 'Vendor team', 'system' => 'System', 'unknown' => 'Unresolved actor'],
        'errors' => [
            'import_sku' => 'Supply a product SKU so this row can be identified safely.',
            'import_boolean' => 'Use 0 or 1 for a featured-product flag.',
            'import_enum' => 'Use a recognized product type or status name or integer value.',
            'import_held' => 'Saved as a draft. Open the product and use its explicit review action before publication.',
            'import_permission' => 'Your current account permissions do not allow this import change. Ask a store publisher to review live content changes.',
            'import_feature_unavailable' => 'Catalog imports are unavailable for this store. Review the store’s feature settings and package before retrying the unfinished rows.',
            'import_failed' => 'This row could not be saved. Check its values and retry it in a new import.',
            'immutable_store' => 'An existing product cannot be moved to another store. Create a separate offer in that store.',
            'immutable_vendor' => 'A product with review history cannot be reassigned to another seller. Create a separate seller offer.',
            'receipt_conflict' => 'This request key already records a different decision or explanation.',
            'changed' => 'The product content or review revision changed. Refresh, read the current content and reconsider before submitting.',
            'submit_state' => 'Save an external vendor draft before submitting it for review. An already published offer does not need another submission.',
            'already_submitted' => 'This content is already awaiting review. Read the latest receipt before submitting again.',
            'already_published' => 'This offer is already published. Unpublish it before requesting a new publication.',
            'reject_state' => 'Only a product awaiting review can be returned for correction.',
            'use_review_action' => 'Use the explicit publish/review action for an external vendor offer; generic edits and imports cannot approve it.',
            'scope' => 'Product ownership and reviewer identity come from your authenticated workspace, not the command body.',
            'request_key' => 'A valid UUID request key is required.',
            'revision' => 'The current positive review revision is required.',
            'fingerprint' => 'The current content fingerprint is required.',
            'message' => 'Explain the submission or decision using 10 to 4000 characters.',
        ],
    ],

    'acl' => [
        'catalog' => 'Catalog',
        'products' => [
            'invalid-slug' => 'Enter a slug without spaces or URL separators.',
            'show' => 'View products',
            'create' => 'Create products',
            'update' => 'Update products',
            'destroy' => 'Delete products',
            'publish' => 'Publish / unpublish products',
            'export' => 'Export products',
            'import' => 'Import products',
        ],
        'attributes' => [
            'manage' => 'Manage attributes',
        ],
        'vendor_products' => [
            'label' => 'Vendor Products',
            'show' => 'View vendor products',
            'create' => 'Create vendor products',
            'update' => 'Update vendor products',
            'destroy' => 'Delete vendor products',
            'submit' => 'Submit vendor products for review',
        ],
    ],

    'products' => [
        'active-limit-reached' => 'This vendor has reached the limit of :limit active products in this store.',
        'created-successfully' => 'Product created successfully.',
        'updated-successfully' => 'Product updated successfully.',
        'deleted-successfully' => 'Product deleted successfully.',
        'not-found' => 'Product not found.',
        'published-successfully' => 'Product published successfully.',
        'unpublished-successfully' => 'Product unpublished successfully.',
        'submitted-for-review' => 'Product submitted for review.',
        'variants-generated' => 'Variants generated successfully.',
        'variant-batch-limit' => 'Each batch can contain up to :limit selected values and generate up to :limit variants. Select fewer values, then generate the rest in another batch.',
        'variant-unknown-value' => 'Select a valid attribute value.',
        'variant-mixed-attributes' => 'Choose values from a single attribute in each row.',
        'variant-duplicate-attribute' => 'Keep all values for the same attribute in one row.',
        'variant-duplicate-value' => 'Select each attribute value only once.',
        'variant-deleted' => 'Variant deleted successfully.',
        'image-uploaded' => 'Image uploaded successfully.',
        'images-reordered' => 'Images reordered successfully.',
        'image-deleted' => 'Image deleted successfully.',
        'image-not-found' => 'Image not found.',
        'sku-already-taken' => 'This SKU is already used by another product in this store.',

        'type' => [
            'simple' => 'Product without variants',
            'variable' => 'Product with variants',
        ],
        'status' => [
            'draft' => 'Draft',
            'active' => 'Active',
            'inactive' => 'Inactive',
            'archived' => 'Archived',
            'under_review' => 'Under Review',
        ],
        'weight_unit' => [
            'g' => 'Grams',
            'kg' => 'Kilograms',
            'lb' => 'Pounds',
        ],

        'export' => [
            'no_products_found' => 'No products found to export.',
            'failed_to_start' => 'Failed to start the export.',
        ],
        'import' => [
            'dispatched' => 'Product import has been queued. Check its progress and row corrections using the import reference.',
        ],
    ],

    'attributes' => [
        'created-successfully' => 'Attribute created successfully.',
        'updated-successfully' => 'Attribute updated successfully.',
        'deleted-successfully' => 'Attribute deleted successfully.',
        'not-found' => 'Attribute not found.',
        'type' => [
            'select' => 'Select',
            'text' => 'Text',
            'color' => 'Color',
            'boolean' => 'Boolean',
        ],
    ],

    'attribute-groups' => [
        'created-successfully' => 'Attribute group created successfully.',
        'updated-successfully' => 'Attribute group updated successfully.',
        'deleted-successfully' => 'Attribute group deleted successfully.',
        'not-found' => 'Attribute group not found.',
    ],

    'attribute-values' => [
        'created-successfully' => 'Attribute value created successfully.',
        'updated-successfully' => 'Attribute value updated successfully.',
        'deleted-successfully' => 'Attribute value deleted successfully.',
        'not-found' => 'Attribute value not found.',
    ],

    'export' => [
        'id' => 'ID',
        'tenant_id' => 'Store ID',
        'vendor_id' => 'Vendor ID',
        'brand_id' => 'Brand ID',
        'type' => 'Type',
        'status' => 'Status',
        'sku' => 'SKU',
        'slug' => 'Slug',
        'name' => 'Name',
        'published_at' => 'Published At',
        'created_at' => 'Created At',
    ],

];
