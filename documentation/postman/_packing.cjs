// Shared operator packing workflow, matching Modules/Shipping routes and requests.
module.exports = ({ folder, item, req }, surface) => {
  const route = 'shipping/orders/:order/packing';
  const options = { v: { order: '1' }, tenantHeader: surface === 'vendor' };
  const body = {
    idempotency_key: '{{packingRequestKey}}',
    expected_revision: '{{packingRevision}}',
    content_fingerprint: '{{packingFingerprint}}',
    message: 'I inspected the purchased quantities and explained this packing decision.',
  };
  const description = 'Read the packing state first. Set packingRevision and packingFingerprint from the current response, and packingRequestKey to a new UUID per decision. Preserve the identical body for an interrupted retry. Different-body replay or stale content returns409. Actor/store/seller fields are not accepted. Read-only access requires shipments.show (vendor.shipments.show for vendors); mutations additionally require shipments.fulfillment or vendor.shipments.fulfillment. Confirmation is not payment, dispatch or delivery.';
  const entries = [
    item('Read Packing State', req('GET', route, options)),
    item('Read Older Packing Receipts', req('GET', route + '/events', { ...options, query: [['before_id', '100', true]] })),
  ];
  if (surface !== 'admin') {
    entries.push(
      item('Save Packing Quantities', req('POST', route + '/save', { ...options, description, body: { ...body, allocations: [{ shipment_id: 1, order_item_id: 1, quantity: 1 }] } })),
      item('Confirm Complete Packing', req('POST', route + '/seal', { ...options, description, body })),
      item('Reopen Packing Before Handoff', req('POST', route + '/reopen', { ...options, description, body })),
      item('Void an Unused Parcel', req('POST', route + '/void-parcel', { ...options, description, body: { ...body, shipment_id: 1 } })),
    );
  }
  return folder('Packing Manifests and Quantity Allocation', entries, description);
};
