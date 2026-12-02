<?php
declare(strict_types=1);

namespace NumNum\UBL;

/**
 * All possible ICD Identificiation Codes that can be used
 * To extend, see also:
 *     https://docs.peppol.eu/poacc/billing/3.0/codelist/eas/
 *     https://docs.peppol.eu/edelivery/codelists/v7.4/Peppol%20Code%20Lists%20-%20Participant%20identifier%20schemes%20v7.4.html
 */
class EASCode
{
    public const string SIRENE = "0002";
    public const string ORGANISATIONSNUMMER = "0007";
    public const string SIRET_CODE = "0009";
    public const string LY_TUNNUS = "0037";
    public const string DUNS_NUMBER = "0060";
    public const string EAN_LOCATION_CODE = "0088";
    public const string DANISH_CHAMBER_OF_COMMERCE_SCHEME_EDIRA = "0096";
    public const string FTI_EDIFORUM_ITALIA_EDIRA = "0097";
    public const string KVK_NETHERLANDS_EDIRA = "0106";
    public const string DIRECTORATES_OF_THE_EUROPEAN_COMMISSION = "0130";
    public const string SIA_OBJECT_IDENTIFIERS = "0135";
    public const string SECETI_OBJECT_IDENTIFIERS = "0142";
    public const string AUSTRALIAN_BUSINESS_NUMBER_SCHEME = "0151";
    public const string SWISS_UIDB = "0183";
    public const string DIGSTORG = "0184";
    public const string CORPORATE_NUMBER_OF_THE_SOCIAL_SECURITY_AND_TAX_NUMBER_SYSTEM = "0188";
    public const string DUTCH_ORIGINATOR_IDENTIFICATION_NUMBER = "0190";
    public const string CENTRE_OF_REGISTERS_AND_INFORMATION_SYSTEMS_OF_THE_MINISTRY_OF_JUSTICE = "0191";
    public const string ENHETSREGISTERET_VED_BRONNOYSUNDREGISTERNE = "0192";
    public const string UBL_BE_PARTY_IDENTIFIER = "0193";
    public const string SINGAPORE_UEN_IDENTIFIER = "0195";
    public const string ICELAND_LEGAL_ID_FOR_INDIVIDUALS_AND_LEGAL_ENTITIES = "0196";
    public const string ERSTORG = "0198";
    public const string LEGAL_ENTITY_IDENTIFIER_LEI = "0199";
    public const string LEGAL_ENTITY_CODE_LITHUANIA = "0200";
    public const string CODICE_UNIVOCO_UNITÀ_ORGANIZZATIVA_IPA = "0201";
    public const string INDIRIZZO_DI_POSTA_ELETTRONICA_CERTIFICATA = "0202";
    public const string LEITWEG_ID = "0204";
    public const string ENTERPRISE_NUMBER = "0208";
    public const string GS1_IDENTIFICATION_KEYS = "0209";
    public const string CODICE_FISCALE = "0210";
    public const string PARTITA_IVA = "0211";
    public const string FINNISH_ORGANIZATION_IDENTIFIER = "0212";
    public const string FINNISH_ORGANIZATION_VALUE_ADD_TAX_IDENTIFIER = "0213";
    public const string NET_SERVICE_ID = "0215";
    public const string OVTCODE = "0216";
    public const string REGISTERED_NUMBER_OF_THE_QUALIFIED_INVOICE_ISSUER_JAPAN = "0221";
    public const string FRCTC_ELECTRONIC_ADDRESS = "0225";
    public const string NATIONAL_EINVOICING_FRAMEWORK_MALAYSIA = "0230";
    public const string DANISH_MINISTRY_OF_THE_INTERIOR_AND_HEALTH = "9901";
    public const string HUNGARY_VAT_NUMBER = "9910";
    public const string BUSINESS_REGISTERS_NETWORK = "9913";
    public const string ÖSTERREICHISCHE_UMSATZSTEUER_IDENTIFIKATIONSNUMMER = "9914";
    public const string ÖSTERREICHISCHES_VERWALTUNGS_BZW_ORGANISATIONSKENNZEICHEN = "9915";
    public const string SOCIETY_FOR_WORLDWIDE_INTERBANK_FINANCIAL_TELECOMMUNICATION_SWIFT = "9918";
    public const string KENNZIFFER_DES_UNTERNEHMENSREGISTERS = "9919";
    public const string AGENCIA_ESPAÑOLA_DE_ADMINISTRACIÓN_TRIBUTARIA = "9920";
    public const string ANDORRA_VATNUMBER = "9922";
    public const string ALBANIA_VATNUMBER = "9923";
    public const string BOSNIA_AND_HERZEGOVINA_VATNUMBER = "9924";
    public const string BELGIUM_VATNUMBER = "9925";
    public const string BULGARIA_VATNUMBER = "9926";
    public const string SWITZERLAND_VATNUMBER = "9927";
    public const string CYPRUS_VATNUMBER = "9928";
    public const string CZECH_REPUBLIC_VATNUMBER = "9929";
    public const string GERMANY_VATNUMBER = "9930";
    public const string ESTONIA_VATNUMBER = "9931";
    public const string UNITED_KINGDOM_VATNUMBER = "9932";
    public const string GREECE_VATNUMBER = "9933";
    public const string CROATIA_VATNUMBER = "9934";
    public const string IRELAND_VATNUMBER = "9935";
    public const string LIECHTENSTEIN_VATNUMBER = "9936";
    public const string LITHUANIA_VATNUMBER = "9937";
    public const string LUXEMBURG_VATNUMBER = "9938";
    public const string LATVIA_VATNUMBER = "9939";
    public const string MONACO_VATNUMBER = "9940";
    public const string MONTENEGRO_VATNUMBER = "9941";
    public const string MACEDONIA_VATNUMBER = "9942";
    public const string MALTA_VATNUMBER = "9943";
    public const string NETHERLANDS_VATNUMBER = "9944";
    public const string POLAND_VATNUMBER = "9945";
    public const string PORTUGAL_VATNUMBER = "9946";
    public const string ROMANIA_VATNUMBER = "9947";
    public const string SERBIA_VATNUMBER = "9948";
    public const string SLOVENIA_VATNUMBER = "9949";
    public const string SLOVAKIA_VATNUMBER = "9950";
    public const string SAN_MARINO_VATNUMBER = "9951";
    public const string TURKEY_VATNUMBER = "9952";
    public const string VATICAN_VATNUMBER = "9953";
    public const string FRANCE_VATNUMBER = "9957";
    public const string EIN_USA_EMPLOYER_IDENTIFICATION_NUMBER = "9959";
}
