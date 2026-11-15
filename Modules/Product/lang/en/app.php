<?php

return [

    'acl' => [
        'catalog' => 'Catalog',
        'products' => [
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
        'active-limit-reached' => 'This vendor has reached the limit of :limit active products in this tenant.',
        'created-successfully' => 'Product created successfully.',
        'updated-successfully' => 'Product updated successfully.',
        'deleted-successfully' => 'Product deleted successfully.',
        'not-found' => 'Product not found.',
        'published-successfully' => 'Product published successfully.',
        'unpublished-successfully' => 'Product unpublished successfully.',
        'submitted-for-review' => 'Product submitted for review.',
        'variants-generated' => 'Variants generated successfully.',
        'variant-deleted' => 'Variant deleted successfully.',
        'image-uploaded' => 'Image uploaded successfully.',
        'images-reordered' => 'Images reordered successfully.',
        'image-deleted' => 'Image deleted successfully.',
        'image-not-found' => 'Image not found.',
        'sku-already-taken' => 'This SKU is already used by another product in this tenant.',

        'type' => [
            'simple' => 'Simple',
            'variable' => 'Variable',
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
            'dispatched' => 'Product import has been queued; you will be notified on completion.',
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
        'tenant_id' => 'Tenant ID',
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
