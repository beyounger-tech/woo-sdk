const assert = require( 'node:assert/strict' );
const vm = require( 'node:vm' );
const script = require( 'node:fs' ).readFileSync( __dirname + '/../assets/blocks.js', 'utf8' );

for ( const iframe of [ false, true ] ) {
	let registered;
	let effects = 0;
	const settings = { description: 'Checkout' };
	if ( iframe ) {
		settings.cardForm = { url: 'https://cashier.example.test/form' };
	}
	const window = {
		wp: { element: {
			createElement: ( type, props, child ) => ( { type, props, child } ),
			useRef: () => ( { current: null } ),
			useEffect: () => { effects++; },
		} },
		wc: {
			wcSettings: { getSetting: key => key === 'beyounger_data' ? settings : null },
			wcBlocksRegistry: { registerPaymentMethod: method => { registered = method; } },
		},
	};
	const document = { addEventListener: () => { assert.ok( iframe ); } };
	vm.runInNewContext( script, { window, document } );
	const rendered = registered.content.type( {} );
	if ( iframe ) {
		assert.equal( rendered.props.className, 'beyounger-card-form-block' );
		assert.ok( effects > 0 );
	} else {
		assert.equal( rendered.child, 'Checkout' );
		assert.equal( effects, 0 );
	}
}
console.log( 'PASS: Blocks uses card form hooks only for iframe mode' );
