<?php
defined('ABSPATH') || exit;
/** Published membership prices from the original public page. No account or management access. */
final class Shades_Membership_Catalogue {
    const URL = 'https://shadesbeach.com/index.php?view=membership';
    static function parse($html) {
        if(!class_exists('DOMDocument'))return Shades_Booking_Membership::error('membership_dom_unavailable','Membership price reading requires the PHP DOM/XML extension on this WordPress server.',503);
        if (!is_string($html) || strlen($html)>1048576) return Shades_Booking_Membership::error('membership_catalogue','Unable to read the original membership prices.',503);
        $previous=libxml_use_internal_errors(true);$doc=new DOMDocument();
        $loaded=$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET);
        libxml_clear_errors();libxml_use_internal_errors($previous);
        if(!$loaded)return Shades_Booking_Membership::error('membership_catalogue','Unable to read the original membership prices.',503);
        $xpath=new DOMXPath($doc);$cards=$xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," members-block ") or contains(concat(" ",normalize-space(@class)," ")," members-block-mobile ")]');
        $packages=array();$offers=array();
        foreach($cards as $card){
            $prices=$xpath->query('.//*[contains(concat(" ",normalize-space(@class)," ")," members-price ")]',$card);
            $links=$xpath->query('.//a[@href]',$card);
            if($prices->length!==1)continue;
            $text=preg_replace('/\s+/u',' ',trim($prices->item(0)->textContent));
            if(!preg_match('/^([0-9]+(?:,[0-9]{3})*(?:\.[0-9]{1,2})?)\s+SAR$/D',$text,$match))return Shades_Booking_Membership::error('membership_catalogue','The original membership price format changed. Contact Shades.',503);
            $price=(float)str_replace(',','',$match[1]);if(!is_finite($price)||$price<=0)return Shades_Booking_Membership::error('membership_catalogue','The original membership price is unavailable.',503);
            $plan=null;
            foreach($links as $link){
                $url=parse_url(html_entity_decode($link->getAttribute('href'),ENT_QUOTES,'UTF-8'));
                if(!$url || (isset($url['host'])&&$url['host']!=='shadesbeach.com'))continue;
                parse_str($url['query']??'',$query);
                if(($query['view']??'')!=='member-apply'||!is_string($query['tier']??null)||!ctype_digit($query['tier'])||!is_string($query['duration']??null)||!ctype_digit($query['duration']))continue;
                $tier=(int)$query['tier'];$months=(int)$query['duration'];
                if(!in_array($tier,array(1,2,3,11),true)||!in_array($months,array(3,6,12),true))continue;
                $plan=array('tier'=>$tier,'months'=>$months,'price'=>$price);break;
            }
            if(!$plan)continue;
            $key=$plan['tier'].':'.$plan['months'];
            if(isset($offers[$key])&&$offers[$key]!==$plan)return Shades_Booking_Membership::error('membership_catalogue','The original membership page shows conflicting prices. Contact Shades.',503);
            $offers[$key]=$plan;
            // The current WordPress design has six-/twelve-month plans. Do not invent IDs for three months.
            $id=$plan['months']===12?$plan['tier']:($plan['months']===6&&$plan['tier']<=3?$plan['tier']+3:0);
            if(!$id)continue;
            $packages[$id]=array('package'=>$id,'servicePackage'=>$plan['tier'],'months'=>$plan['months'],'price'=>$price,'members'=>$plan['tier']===3?4:($plan['tier']===2?2:1));
        }
        if(!$packages)return Shades_Booking_Membership::error('membership_catalogue','No usable prices were found on the original membership page.',503);
        ksort($packages);
        return array('currency'=>'SAR','packages'=>array_values($packages),'offers'=>array_values($offers),'source'=>self::URL,'priceKind'=>'published','applicationEnabled'=>false);
    }
    static function get() {
        $cached=get_transient('shades_live_membership_catalogue_v1');if(is_array($cached))return $cached;
        $response=wp_safe_remote_request(self::URL,array('method'=>'GET','timeout'=>20,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>1048576,'user-agent'=>'ShadesBookingMembership/'.Shades_Booking_Connector::VERSION));
        if(is_wp_error($response))return Shades_Booking_Membership::error('membership_live_connection','This WordPress server could not reach the original membership price page.',503);
        if(wp_remote_retrieve_response_code($response)!==200)return Shades_Booking_Membership::error('membership_live_http','The original membership price page did not return a successful response.',503);
        $parsed=self::parse(wp_remote_retrieve_body($response));
        if(!is_wp_error($parsed))set_transient('shades_live_membership_catalogue_v1',$parsed,5*MINUTE_IN_SECONDS);
        return $parsed;
    }
}
