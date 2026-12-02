<?php
declare(strict_types=1);

namespace NumNum\UBL;

/**
 * All possible Payment Means Codes that can be used
 * To extend, see also: https://docs.peppol.eu/poacc/billing/3.0/codelist/UNCL4461/
 */
class UNCL4461
{
    public const string INSTRUMENT_NOT_DEFINED = "1";
    public const string AUTOMATED_CLEARING_HOUSE_CREDIT = "2";
    public const string AUTOMATED_CLEARING_HOUSE_DEBIT = "3";
    public const string ACH_DEMAND_DEBIT_REVERSAL = "4";
    public const string ACH_DEMAND_CREDIT_REVERSAL = "5";
    public const string ACH_DEMAND_CREDIT = "6";
    public const string ACH_DEMAND_DEBIT = "7";
    public const string HOLD = "8";
    public const string NATIONAL_OR_REGIONAL_CLEARING = "9";
    public const string IN_CASH = "10";
    public const string ACH_SAVINGS_CREDIT_REVERSAL = "11";
    public const string ACH_SAVINGS_DEBIT_REVERSAL = "12";
    public const string ACH_SAVINGS_CREDIT = "13";
    public const string ACH_SAVINGS_DEBIT = "14";
    public const string BOOKENTRY_CREDIT = "15";
    public const string BOOKENTRY_DEBIT = "16";
    public const string ACH_DEMAND_CASH_CONCENTRATION_OR_DISBURSEMENT_CREDIT = "17";
    public const string ACH_DEMAND_CASH_CONCENTRATION_OR_DISBURSEMENT_DEBIT = "18";
    public const string ACH_DEMAND_CORPORATE_TRADE_PAYMENT_CREDIT = "19";
    public const string CHEQUE = "20";
    public const string BANKERS_DRAFT = "21";
    public const string CERTIFIED_BANKERS_DRAFT = "22";
    public const string BANK_CHEQUE_ISSUED_BY_A_BANKING_OR_SIMILAR_ESTABLISHMENT = "23";
    public const string BILL_OF_EXCHANGE_AWAITING_ACCEPTANCE = "24";
    public const string CERTIFIED_CHEQUE = "25";
    public const string LOCAL_CHEQUE = "26";
    public const string ACH_DEMAND_CORPORATE_TRADE_PAYMENT_DEBIT = "27";
    public const string ACH_DEMAND_CORPORATE_TRADE_EXCHANGE_CREDIT = "28";
    public const string ACH_DEMAND_CORPORATE_TRADE_EXCHANGE_DEBIT = "29";
    public const string CREDIT_TRANSFER = "30";
    public const string DEBIT_TRANSFER = "31";
    public const string ACH_DEMAND_CASH_CONCENTRATION_OR_DISBURSEMENT_PLUS_CREDIT = "32";
    public const string ACH_DEMAND_CASH_CONCENTRATION_OR_DISBURSEMENT_PLUS_DEBIT = "33";
    public const string ACH_PREARRANGED_PAYMENT_AND_DEPOSIT = "34";
    public const string ACH_SAVINGS_CASH_CONCENTRATION_OR_DISBURSEMENT_CREDIT = "35";
    public const string ACH_SAVINGS_CASH_CONCENTRATION_OR_DISBURSEMENT_DEBIT = "36";
    public const string ACH_SAVINGS_CORPORATE_TRADE_PAYMENT_CREDIT = "37";
    public const string ACH_SAVINGS_CORPORATE_TRADE_PAYMENT_DEBIT = "38";
    public const string ACH_SAVINGS_CORPORATE_TRADE_EXCHANGE_CREDIT = "39";
    public const string ACH_SAVINGS_CORPORATE_TRADE_EXCHANGE_DEBIT = "40";
    public const string ACH_SAVINGS_CASH_CONCENTRATION_OR_DISBURSEMENT_PLUS_CREDIT = "41";
    public const string PAYMENT_TO_BANK_ACCOUNT = "42";
    public const string ACH_SAVINGS_CASH_CONCENTRATION_OR_DISBURSEMENT_PLUS_DEBIT = "43";
    public const string ACCEPTED_BILL_OF_EXCHANGE = "44";
    public const string REFERENCED_HOME_BANKING_CREDIT_TRANSFER = "45";
    public const string INTERBANK_DEBIT_TRANSFER = "46";
    public const string HOME_BANKING_DEBIT_TRANSFER = "47";
    public const string BANK_CARD = "48";
    public const string DIRECT_DEBIT = "49";
    public const string PAYMENT_BY_POSTGIRO = "50";
    public const string FR_NORME_6_97_TELEREGLEMENT_CFONB = "51";
    public const string URGENT_COMMERCIAL_PAYMENT = "52";
    public const string URGENT_TREASURY_PAYMENT = "53";
    public const string CREDIT_CARD = "54";
    public const string DEBIT_CARD = "55";
    public const string BANKGIRO = "56";
    public const string STANDING_AGREEMENT = "57";
    public const string SEPA_CREDIT_TRANSFER = "58";
    public const string SEPA_DIRECT_DEBIT = "59";
    public const string PROMISSORY_NOTE = "60";
    public const string PROMISSORY_NOTE_SIGNED_BY_THE_DEBTOR = "61";
    public const string PROMISSORY_NOTE_SIGNED_BY_THE_DEBTOR_AND_ENDORSED_BY_A_BANK = "62";
    public const string PROMISSORY_NOTE_SIGNED_BY_THE_DEBTOR_AND_ENDORSED_BY_A_THIRD_PARTY = "63";
    public const string PROMISSORY_NOTE_SIGNED_BY_A_BANK = "64";
    public const string PROMISSORY_NOTE_SIGNED_BY_A_BANK_AND_ENDORSED_BY_ANOTHER_BANK = "65";
    public const string PROMISSORY_NOTE_SIGNED_BY_A_THIRD_PARTY = "66";
    public const string PROMISSORY_NOTE_SIGNED_BY_A_THIRD_PARTY_AND_ENDORSED_BY_A_BANK = "67";
    public const string ONLINE_PAYMENT_SERVICE = "68";
    public const string BILL_DRAWN_BY_THE_CREDITOR_ON_THE_DEBTOR = "70";
    public const string BILL_DRAWN_BY_THE_CREDITOR_ON_A_BANK = "74";
    public const string BILL_DRAWN_BY_THE_CREDITOR_ENDORSED_BY_ANOTHER_BANK = "75";
    public const string BILL_DRAWN_BY_THE_CREDITOR_ON_A_BANK_AND_ENDORSED_BY_A_THIRD_PARTY = "76";
    public const string BILL_DRAWN_BY_THE_CREDITOR_ON_A_THIRD_PARTY = "77";
    public const string BILL_DRAWN_BY_CREDITOR_ON_THIRD_PARTY_ACCEPTED_AND_ENDORSED_BY_BANK = "78";
    public const string NOT_TRANSFERABLE_BANKERS_DRAFT = "91";
    public const string NOT_TRANSFERABLE_LOCAL_CHEQUE = "92";
    public const string REFERENCE_GIRO = "93";
    public const string URGENT_GIRO = "94";
    public const string FREE_FORMAT_GIRO = "95";
    public const string REQUESTED_METHOD_FOR_PAYMENT_WAS_NOT_USED = "96";
    public const string CLEARING_BETWEEN_PARTNERS = "97";
    public const string MUTUALLY_DEFINED = "ZZZ";
}
