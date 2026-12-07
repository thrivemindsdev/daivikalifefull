// Worldwide country list (India first, then alphabetical) and shared shipping/country helpers.
// Keep in step with backend/public/js/countries.js and backend/app/Services/Countries.php.

export const COUNTRIES = [
  'India',
  'Afghanistan',
  'Albania',
  'Algeria',
  'Andorra',
  'Angola',
  'Antigua and Barbuda',
  'Argentina',
  'Armenia',
  'Australia',
  'Austria',
  'Azerbaijan',
  'Bahamas',
  'Bahrain',
  'Bangladesh',
  'Barbados',
  'Belarus',
  'Belgium',
  'Belize',
  'Benin',
  'Bhutan',
  'Bolivia',
  'Bosnia and Herzegovina',
  'Botswana',
  'Brazil',
  'Brunei',
  'Bulgaria',
  'Burkina Faso',
  'Burundi',
  'Cabo Verde',
  'Cambodia',
  'Cameroon',
  'Canada',
  'Central African Republic',
  'Chad',
  'Chile',
  'China',
  'Colombia',
  'Comoros',
  'Congo',
  'Costa Rica',
  'Croatia',
  'Cuba',
  'Cyprus',
  'Czech Republic',
  'Democratic Republic of the Congo',
  'Denmark',
  'Djibouti',
  'Dominica',
  'Dominican Republic',
  'Ecuador',
  'Egypt',
  'El Salvador',
  'Equatorial Guinea',
  'Eritrea',
  'Estonia',
  'Eswatini',
  'Ethiopia',
  'Fiji',
  'Finland',
  'France',
  'Gabon',
  'Gambia',
  'Georgia',
  'Germany',
  'Ghana',
  'Greece',
  'Grenada',
  'Guatemala',
  'Guinea',
  'Guinea-Bissau',
  'Guyana',
  'Haiti',
  'Honduras',
  'Hong Kong',
  'Hungary',
  'Iceland',
  'Indonesia',
  'Iran',
  'Iraq',
  'Ireland',
  'Israel',
  'Italy',
  'Ivory Coast',
  'Jamaica',
  'Japan',
  'Jordan',
  'Kazakhstan',
  'Kenya',
  'Kiribati',
  'Kuwait',
  'Kyrgyzstan',
  'Laos',
  'Latvia',
  'Lebanon',
  'Lesotho',
  'Liberia',
  'Libya',
  'Liechtenstein',
  'Lithuania',
  'Luxembourg',
  'Macau',
  'Madagascar',
  'Malawi',
  'Malaysia',
  'Maldives',
  'Mali',
  'Malta',
  'Marshall Islands',
  'Mauritania',
  'Mauritius',
  'Mexico',
  'Micronesia',
  'Moldova',
  'Monaco',
  'Mongolia',
  'Montenegro',
  'Morocco',
  'Mozambique',
  'Myanmar',
  'Namibia',
  'Nauru',
  'Nepal',
  'Netherlands',
  'New Zealand',
  'Nicaragua',
  'Niger',
  'Nigeria',
  'North Korea',
  'North Macedonia',
  'Norway',
  'Oman',
  'Pakistan',
  'Palau',
  'Palestine',
  'Panama',
  'Papua New Guinea',
  'Paraguay',
  'Peru',
  'Philippines',
  'Poland',
  'Portugal',
  'Qatar',
  'Romania',
  'Russia',
  'Rwanda',
  'Saint Kitts and Nevis',
  'Saint Lucia',
  'Saint Vincent and the Grenadines',
  'Samoa',
  'San Marino',
  'Sao Tome and Principe',
  'Saudi Arabia',
  'Senegal',
  'Serbia',
  'Seychelles',
  'Sierra Leone',
  'Singapore',
  'Slovakia',
  'Slovenia',
  'Solomon Islands',
  'Somalia',
  'South Africa',
  'South Korea',
  'South Sudan',
  'Spain',
  'Sri Lanka',
  'Sudan',
  'Suriname',
  'Sweden',
  'Switzerland',
  'Syria',
  'Taiwan',
  'Tajikistan',
  'Tanzania',
  'Thailand',
  'Timor-Leste',
  'Togo',
  'Tonga',
  'Trinidad and Tobago',
  'Tunisia',
  'Turkey',
  'Turkmenistan',
  'Tuvalu',
  'Uganda',
  'Ukraine',
  'United Arab Emirates',
  'United Kingdom',
  'United States',
  'Uruguay',
  'Uzbekistan',
  'Vanuatu',
  'Vatican City',
  'Venezuela',
  'Vietnam',
  'Yemen',
  'Zambia',
  'Zimbabwe',
];

export const INTERNATIONAL_COUNTRIES = COUNTRIES.filter((c) => c !== 'India');
export const REST_OF_WORLD = 'Rest of World';
export const DEFAULT_INTERNATIONAL_SHIPPING_RATE = 1500;

export function isIndiaCountry(country) {
  const c = String(country || '').trim().toLowerCase();
  return c === '' || c === 'india' || c === 'in';
}

export function normalizeCountry(country) {
  return isIndiaCountry(country) ? 'India' : String(country).trim();
}

export function computeZoneAdditionalCost(zone, items = []) {
  const rules = Array.isArray(zone?.rules) ? zone.rules : [];
  if (!items.length || !rules.length) return 0;
  const lc = (v) => String(v || '').toLowerCase().trim();
  let extra = 0;
  items.forEach((item) => {
    if (item.isFreeGift) return;
    const col = lc(item.gender);
    const cat = lc(item.category);
    const qty = Number(item.qty || item.quantity) || 1;
    const rule =
      rules.find((r) => lc(r.collection) === col && lc(r.category) === cat) ||
      rules.find((r) => lc(r.collection) === 'all' && lc(r.category) === cat) ||
      rules.find((r) => lc(r.collection) === col && lc(r.category) === 'all') ||
      rules.find((r) => lc(r.collection) === 'all' && lc(r.category) === 'all');
    if (rule) extra += (Number(rule.rate) || 0) * qty;
  });
  return extra;
}

export function computeShippingCharge({
  country = 'India',
  state = '',
  subtotal = 0,
  items = [],
  zones = [],
  freeShippingThreshold = 600,
  internationalShippingRate = DEFAULT_INTERNATIONAL_SHIPPING_RATE,
  internationalFreeShippingThreshold = 0,
}) {
  const lc = (v) => String(v || '').toLowerCase().trim();
  const normCountry = normalizeCountry(country);

  if (isIndiaCountry(normCountry)) {
    if (!state) return 0;
    if (subtotal >= freeShippingThreshold) return 0;
    const matchedZone = (zones || []).find((z) =>
      Array.isArray(z.states) && z.states.some((st) => lc(st) === lc(state))
    );
    if (!matchedZone) return 100;
    return (Number(matchedZone.rate) || 0) + computeZoneAdditionalCost(matchedZone, items);
  }

  const intlThreshold = Number(internationalFreeShippingThreshold) || 0;
  if (intlThreshold > 0 && subtotal >= intlThreshold) return 0;

  const intlZones = (zones || []).filter((z) => Array.isArray(z.countries) && z.countries.length > 0);
  const exactZone = intlZones.find((z) => z.countries.some((c) => lc(c) === lc(normCountry)));
  const fallbackZone = intlZones.find((z) =>
    z.countries.some((c) => lc(c) === 'rest of world' || c === '*')
  );
  const matched = exactZone || fallbackZone;

  if (matched) {
    return (Number(matched.rate) || 0) + computeZoneAdditionalCost(matched, items);
  }
  const fallbackRate = Number(internationalShippingRate);
  return Number.isFinite(fallbackRate) && fallbackRate >= 0
    ? fallbackRate
    : DEFAULT_INTERNATIONAL_SHIPPING_RATE;
}
