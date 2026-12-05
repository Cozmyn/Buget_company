<?php
namespace App\Domain\Catalogs;

/** Version 1 defaults, frozen for migration/reproducibility. */
final class DefaultTaxonomy
{
    public const INCOME = [
        'Venituri operaționale'=>['Vânzări produse', 'Vânzări servicii', 'Contracte lunare / abonamente', 'Proiecte și lucrări', 'Comisioane', 'Dobânzi și venituri financiare', 'Subvenții și finanțări', 'Alte venituri operaționale'],
        'Venituri financiare și excepționale'=>['Dobânzi bancare', 'Venituri din investiții', 'Vânzări active', 'recuperări de creanțe', 'Alte venituri excepționale'],
    ];
    public const EXPENSE = [
        'Costuri directe / producție'=>['Materii prime', 'Materiale', 'Ambalaje', 'Merchandising', 'Costuri de producție', 'Lucrări și servicii externe', 'Transport și logistică', 'Depozitare și stocare', 'Costuri de achiziție mărfuri'],
        'Personal'=>['Salarii', 'Contribuții sociale și taxe salariale', 'Prime și bonusuri', 'Diurne și deplasări', 'Training și dezvoltare personal', 'Recrutare', 'Beneficii angajați', 'Alte costuri cu personalul'],
        'Marketing și vânzări'=>['Publicitate online', 'Publicitate offline', 'Social media', 'Website și landing pages', 'Design și branding', 'Evenimente și târguri', 'Materiale promoționale', 'Comisioane agenți', 'Alte costuri de marketing'],
        'IT și software'=>['Hosting și domenii', 'Licențe software', 'Abonamente SaaS', 'Dezvoltare software', 'Mentenanță IT', 'Echipamente IT', 'Securitate cibernetică', 'Alte costuri IT'],
        'Birou și administrativ'=>['Chirie birou', 'Utilități birou', 'Internet și telefonie', 'Mobilă și echipamente', 'Consumabile birou', 'Curățenie', 'Securitate', 'Alte costuri administrative'],
        'Juridic, contabil și fiscal'=>['Contabilitate', 'Consultanță juridică', 'Audit', 'Taxe și impozite', 'Autorizații și taxe administrative', 'Alte costuri juridice sau fiscale'],
        'Bancă și finanțe'=>['Comisioane bancare', 'Dobânzi împrumuturi', 'Dobânzi carduri', 'Schimb valutar', 'Asigurări', 'Alte costuri financiare'],
        'Transport și deplasări'=>['Combustibil', 'Întreținere auto', 'Asigurare auto', 'Rovinietă și taxe auto', 'Taxi și ride-sharing', 'Bilete transport', 'Cazare', 'Alte costuri de deplasare'],
        'Mentenanță și facilități'=>['Mentenanță echipamente', 'Reparații', 'Întreținere clădire', 'Utilități producție', 'Securitate și monitorizare', 'Alte costuri de mentenanță'],
        'Alte cheltuieli'=>['Cheltuieli neprevăzute', 'Penalități și dobânzi', 'Donații și sponsorizări', 'Alte cheltuieli operaționale'],
    ];
}
