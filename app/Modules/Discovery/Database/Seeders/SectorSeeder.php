<?php

namespace App\Modules\Discovery\Database\Seeders;

use App\Modules\Discovery\Domain\Models\Sector;
use Illuminate\Database\Seeder;

/**
 * Initial B2B taxonomy (12 sectors + subsectors) for Astra Nexus' target market. ICP fit values follow
 * docs/LEAD_SCORING_MODEL.md §3 and are editable in Discovery › Sectors. Idempotent: existing sectors are not modified.
 */
class SectorSeeder extends Seeder
{
    /** code => [es, en, icp_fit, google_types, terms es, terms pt, subsectors [code => [es, en, terms es]]] */
    public const SECTORS = [
        'distribution' => ['Distribución, importación y mayoristas', 'Distribution, import and wholesale', 90, ['wholesaler', 'warehouse_store'], ['distribuidora', 'importadora', 'mayorista'], ['distribuidora', 'importadora', 'atacadista'], [
            'distribution.food' => ['Distribución de alimentos y bebidas', 'Food and beverage distribution', ['distribuidora de alimentos', 'distribuidora de bebidas']],
            'distribution.pharma' => ['Distribución farmacéutica y médica', 'Pharmaceutical and medical distribution', ['distribuidora farmacéutica', 'insumos médicos']],
            'distribution.industrial' => ['Insumos industriales y ferretería mayorista', 'Industrial supplies', ['insumos industriales', 'ferretería mayorista']],
            'distribution.tech' => ['Tecnología y electrodomésticos', 'Technology and appliances', ['importadora de tecnología', 'distribuidora de electrodomésticos']],
        ]],
        'retail' => ['Retail con sucursales', 'Multi-branch retail', 75, ['department_store', 'supermarket', 'home_improvement_store', 'electronics_store', 'furniture_store', 'clothing_store'], ['cadena de tiendas', 'supermercado', 'tienda por departamentos'], ['rede de lojas', 'supermercado'], [
            'retail.grocery' => ['Supermercados', 'Supermarkets', ['supermercado']],
            'retail.home' => ['Hogar, ferretería y construcción', 'Home and hardware', ['ferretería', 'materiales de construcción']],
            'retail.fashion' => ['Moda y calzado', 'Fashion and footwear', ['tienda de ropa', 'zapatería']],
        ]],
        'agroindustry' => ['Agroindustria y exportación', 'Agribusiness and export', 85, [], ['agroindustria', 'exportadora', 'agropecuaria'], ['agroindústria', 'exportadora'], [
            'agroindustry.grains' => ['Granos y oleaginosas', 'Grains and oilseeds', ['acopio de granos', 'soya', 'oleaginosas']],
            'agroindustry.livestock' => ['Ganadería y frigoríficos', 'Livestock and meat processing', ['frigorífico', 'ganadera']],
            'agroindustry.inputs' => ['Insumos agrícolas y maquinaria', 'Agricultural inputs and machinery', ['agroquímicos', 'maquinaria agrícola']],
        ]],
        'manufacturing' => ['Manufactura e industria', 'Manufacturing', 80, [], ['fábrica', 'industria', 'planta industrial'], ['fábrica', 'indústria'], [
            'manufacturing.food' => ['Alimentos y bebidas', 'Food and beverages', ['fábrica de alimentos', 'embotelladora']],
            'manufacturing.plastics' => ['Plásticos y envases', 'Plastics and packaging', ['fábrica de plásticos', 'envases']],
            'manufacturing.textile' => ['Textil y confección', 'Textile and apparel', ['textil', 'confecciones']],
        ]],
        'healthcare' => ['Salud privada', 'Private healthcare', 85, ['hospital', 'doctor', 'dentist', 'medical_lab', 'physiotherapist'], ['clínica', 'centro médico', 'laboratorio clínico'], ['clínica', 'centro médico'], [
            'healthcare.clinics' => ['Clínicas y hospitales', 'Clinics and hospitals', ['clínica', 'hospital privado']],
            'healthcare.labs' => ['Laboratorios y diagnóstico', 'Laboratories and diagnostics', ['laboratorio clínico', 'centro de diagnóstico']],
            'healthcare.dental' => ['Odontología', 'Dental care', ['clínica dental']],
        ]],
        'education' => ['Educación privada', 'Private education', 80, ['university', 'school', 'secondary_school', 'preschool'], ['universidad privada', 'instituto', 'colegio privado'], ['universidade', 'escola particular'], [
            'education.higher' => ['Universidades e institutos', 'Universities and institutes', ['universidad privada', 'instituto técnico']],
            'education.schools' => ['Colegios', 'Schools', ['colegio privado', 'unidad educativa']],
            'education.training' => ['Capacitación y academias', 'Training and academies', ['academia', 'centro de capacitación']],
        ]],
        'finance' => ['Financieras y cooperativas', 'Financial services and cooperatives', 70, ['bank', 'insurance_agency', 'accounting'], ['cooperativa de ahorro', 'entidad financiera', 'aseguradora'], ['cooperativa de crédito', 'financeira'], [
            'finance.cooperatives' => ['Cooperativas de ahorro y crédito', 'Credit unions', ['cooperativa de ahorro y crédito']],
            'finance.microfinance' => ['Microfinancieras', 'Microfinance', ['institución financiera de desarrollo', 'microfinanciera']],
            'finance.insurance' => ['Seguros y corredores', 'Insurance and brokers', ['aseguradora', 'corredora de seguros']],
        ]],
        'construction' => ['Construcción e inmobiliarias', 'Construction and real estate', 80, ['real_estate_agency', 'general_contractor'], ['constructora', 'inmobiliaria'], ['construtora', 'imobiliária'], [
            'construction.builders' => ['Constructoras', 'Construction companies', ['constructora', 'empresa constructora']],
            'construction.real_estate' => ['Inmobiliarias y desarrolladoras', 'Real estate developers', ['inmobiliaria', 'desarrolladora inmobiliaria']],
        ]],
        'logistics' => ['Logística y transporte', 'Logistics and transport', 85, ['moving_company', 'storage', 'courier_service', 'truck_stop'], ['empresa de transporte', 'logística', 'courier'], ['transportadora', 'logística'], [
            'logistics.freight' => ['Transporte de carga', 'Freight transport', ['transporte de carga', 'transporte pesado']],
            'logistics.courier' => ['Mensajería y courier', 'Courier', ['courier', 'mensajería']],
            'logistics.warehousing' => ['Almacenes y operadores logísticos', 'Warehousing and 3PL', ['almacén logístico', 'operador logístico']],
        ]],
        'hospitality' => ['Hotelería y turismo', 'Hospitality and tourism', 60, ['hotel', 'resort_hotel', 'travel_agency', 'lodging'], ['hotel', 'agencia de viajes'], ['hotel', 'agência de viagens'], [
            'hospitality.hotels' => ['Hoteles y cadenas hoteleras', 'Hotels and chains', ['hotel', 'cadena hotelera']],
            'hospitality.travel' => ['Agencias de viajes y operadores', 'Travel agencies and operators', ['agencia de viajes', 'operador turístico']],
        ]],
        'professional_services' => ['Servicios profesionales', 'Professional services', 65, ['accounting', 'lawyer', 'insurance_agency'], ['estudio contable', 'estudio jurídico', 'consultora'], ['escritório de contabilidade', 'consultoria'], [
            'professional_services.accounting' => ['Contabilidad y auditoría', 'Accounting and audit', ['estudio contable', 'auditoría']],
            'professional_services.legal' => ['Estudios jurídicos', 'Law firms', ['estudio jurídico', 'abogados']],
            'professional_services.consulting' => ['Consultoras', 'Consulting', ['consultora', 'consultoría empresarial']],
        ]],
        'food_service' => ['Restaurantes y gastronomía', 'Restaurants and food service', 30, ['restaurant', 'cafe', 'bar', 'bakery', 'meal_takeaway', 'fast_food_restaurant', 'pizza_restaurant'], ['restaurante', 'cadena de restaurantes'], ['restaurante'], [
            'food_service.chains' => ['Cadenas y franquicias', 'Chains and franchises', ['cadena de restaurantes', 'franquicia de comida']],
            'food_service.independent' => ['Restaurantes independientes', 'Independent restaurants', ['restaurante']],
        ]],
    ];

    public function run(): void
    {
        $sort = 0;
        foreach (self::SECTORS as $code => [$es, $en, $fit, $types, $termsEs, $termsPt, $subsectors]) {
            $parent = Sector::firstOrCreate(['code' => $code], [
                'name_es' => $es, 'name_en' => $en, 'icp_fit' => $fit, 'google_types' => $types,
                'search_terms' => ['es' => $termsEs, 'pt' => $termsPt, 'en' => [mb_strtolower($en)]], 'sort' => $sort += 10,
            ]);
            $subSort = 0;
            foreach ($subsectors as $subCode => [$subEs, $subEn, $subTerms]) {
                Sector::firstOrCreate(['code' => $subCode], [
                    'parent_id' => $parent->id, 'name_es' => $subEs, 'name_en' => $subEn, 'icp_fit' => $fit,
                    'google_types' => [], 'search_terms' => ['es' => $subTerms, 'en' => [mb_strtolower($subEn)]], 'sort' => $subSort += 10,
                ]);
            }
        }
    }
}
