/** Run: node tests/local-payment-blocks.js */
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const methods = ['beyounger_ideal', 'beyounger_blik', 'beyounger_payu', 'beyounger_bancomat_pay'];
const registered = [];
const createElement = (type, props, ...children) => ({type, props, children});
const context = {
 document: {addEventListener() {}},
 window: {
  wp: {htmlEntities: {decodeEntities: s => s}, element: {createElement}},
  wc: {
   wcSettings: {getSetting: key => methods.some(name => key === name + '_data') ? {title: key, description: 'Confirm in your banking app.', icon: 'local-logo.svg', orderLimits: {min: '10', max: '100'}} : null},
   wcBlocksRegistry: {registerPaymentMethod: method => registered.push(method)},
  },
 },
};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname, '../assets/blocks.js'), 'utf8'), context);
assert.deepEqual(registered.map(method => method.name), methods);
for (const method of registered) {
 const args = amount => ({cartTotals: {total_price: amount, currency_minor_unit: 2}});
 assert.equal(method.canMakePayment(args('999')), false);
 assert.equal(method.canMakePayment(args('1000')), true);
 assert.equal(method.canMakePayment(args('10000')), true);
 assert.equal(method.canMakePayment(args('10001')), false);
 assert.equal(method.content.type().children[0], 'Confirm in your banking app.');
 assert.equal(method.label.type().children[0][0].props.src, 'local-logo.svg');
 console.log(`PASS ${method.name}: block registration, description, logo, amount boundaries`);
}
