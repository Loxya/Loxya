import pick from 'lodash/pick';
import { dataFactory } from './@utils';

const data = [
    {
        id: 1,
        legal_name: 'Testing, Inc',
        is_public_entity: false,
        is_association: false,
        is_unregistered: false,
        is_vat_exempted: false,
        registration_id: '12345678900001',
        association_identifier: null,
        vat_number: 'FR32123456789',
        invoice_identifier: '0225:123456789_LOCATION',
        service_code: null,
        street: '10 avenue de la gare',
        additional_street: 'Bâtiment D',
        postal_code: '74000',
        administrative_area: null,
        locality: 'Annecy',
        country: 'FR',
        address: (
            `10 avenue de la gare\n` +
            `Bâtiment D\n` +
            `74000 Annecy`
        ),
        phone: '+33123456789',
        note: `Anciennement Machin, Inc.`,
    },
    {
        id: 2,
        legal_name: 'Obscure',
        is_public_entity: false,
        is_association: false,
        is_unregistered: false,
        is_vat_exempted: false,
        registration_id: 'CHE-123.456.789',
        association_identifier: null,
        vat_number: 'CHE-123.456.789 TVA',
        invoice_identifier: null,
        service_code: null,
        street: `Rue de Cornavin, 1`,
        additional_street: null,
        postal_code: null,
        administrative_area: null,
        locality: '1000',
        country: 'CH',
        address: (
            `Rue de Cornavin, 1\n` +
            `1000 Lausanne`
        ),
        phone: '+41211234567',
        note: null,
    },
    {
        id: 3,
        legal_name: 'Les Amis du Patrimoine',
        is_public_entity: false,
        is_association: true,
        is_unregistered: true,
        is_vat_exempted: true,
        registration_id: null,
        association_identifier: 'W751234567',
        vat_number: null,
        invoice_identifier: null,
        service_code: null,
        street: '3 rue des Bénévoles',
        additional_street: null,
        postal_code: '75011',
        administrative_area: null,
        locality: 'Paris',
        country: 'FR',
        address: (
            `3 rue des Bénévoles\n` +
            `75011 Paris`
        ),
        phone: null,
        note: null,
    },
];

//
// - Exports
//

/** @type {import('./@utils').FactoryReturnType} */
const asSummary = dataFactory(data, (company) => (
    pick(company, [
        'id',
        'legal_name',
        'registration_id',
        'vat_number',
        'address',
        'country',
    ])
));

/** @type {import('./@utils').FactoryReturnType} */
const asDefault = dataFactory(data);

export default {
    default: asDefault,
    summary: asSummary,
};
