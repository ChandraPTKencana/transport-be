<?php
//app/Helpers/Envato/User.php
namespace App\Helpers;

use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use JsonSerializable;

use Illuminate\Support\Facades\DB;
use File;
use Illuminate\Support\Facades\Request;
use App\Exceptions\MyException;
use App\Model\User;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
class MyLib
{
  public static $exist_item_no = "000.00.000"; // use in itemcontrollers
  public static $en_de_skey = "yUX3-t.r}F2LpAF=tuX|84w9MjSx{qnl"; // use in itemcontrollers
  public static $en_de_iv = "P2R[-Q<pH5J^IT>A"; // use in itemcontrollers
  // public static $total_question = 10;
  // public static $correct_value = 1;
  // public static $incorrect_value = 0;
  public static $list_pabrik    = ["KPN","KAS","KUS","ARP","KAP","SMP"];
  // public static $pub_ip_pabrik  = ["103.228.242.60:8888","119.11.204.166:8888","103.228.242.61:8888","103.228.240.89:8888","116.254.98.142:8888","119.11.204.168:8888"];
  // public static $loc_ip_pabrik  = ["10.10.26.197","10.10.88.197","10.10.29.196","10.10.30.196","10.10.7.197","10.10.77.196"];
  public static $min_transfer = 10000;

  public static function checkScope($user, $allowed_scopes = [], $msg = "Forbidden", $return = false)
  {
    $scopes = $user->listPermissions();
    $has_value = count(array_intersect($allowed_scopes, $scopes));
    if ($return) {
      return $has_value;
    }

    if ($has_value == 0) {
      throw new MyException(["message" => $msg], 403);
    }
  }

  public static function checkDataScope($user, $allowed_scopes = [])
  {
    $scopes = $user->data_permissions->pluck("in_one_line")->toArray();
    $has_value = count(array_intersect($allowed_scopes, $scopes));
    return $has_value;
  }

  public static function checkActionScope($user, $allowed_scopes = [])
  {
    $scopes = $user->action_permissions->pluck("in_one_line")->toArray();
    $has_value = count(array_intersect($allowed_scopes, $scopes));
    return $has_value;
  }

  public static function emptyStrToNull($var)
  {
    return $var == "" ? null : $var;
  }

  public static function beOneSpaces($var)
  {
    $var = trim($var);
    $var = preg_replace('/\s+/', ' ', $var);
    return $var;
  }

  public static function textToLink($var)
  {
    $var = strtolower(self::beOneSpaces($var));
    $var = str_replace(' ', '_', $var);
    return $var;
  }

  public static function objsToArray($objs){
    return $objs->map(function ($item) {
      return array_map('utf8_encode', (array)$item);
    })->toArray();
  }

  protected static function normalizeGeometry($value)
  {
      if ($value === null) {
          return null;
      }

      // Jika sudah string WKT
      if (is_string($value) && stripos($value, 'POLYGON') === 0) {
          return self::normalizeWkt($value);
      }

      // Jika array (GeoJSON style)
      if (is_array($value)) {
          // Format baru yang Anda set: ['type' => 'POLYGON', 'coordinates' => 'POLYGON(...)']
          if (isset($value['coordinates']) && is_string($value['coordinates'])) {
              return self::normalizeWkt($value['coordinates']);
          }

          // Format GeoJSON asli
          if (isset($value['type']) && isset($value['coordinates']) && is_array($value['coordinates'])) {
              return self::geoJsonToNormalizedWkt($value);
          }
      }

      // Fallback
      return self::valueToString($value);
  }

  protected static function normalizeWkt(string $wkt): string
  {
      // Hilangkan spasi berlebih, ubah ke uppercase type, round koordinat jika perlu
      $wkt = preg_replace('/\s+/', ' ', trim($wkt));
      $wkt = preg_replace('/POLYGON\s*\(/i', 'POLYGON(', $wkt);

      // Opsional: round koordinat ke 7 digit desimal (akurasi ~1cm)
      $wkt = preg_replace_callback(
          '/(-?\d+\.\d+)/',
          function ($m) {
              return number_format((float)$m[1], 7, '.', '');
          },
          $wkt
      );

      return $wkt;
  }

  protected static function geoJsonToNormalizedWkt(array $geojson): string
  {
      $type = strtoupper($geojson['type'] ?? 'POLYGON');
      $coords = $geojson['coordinates'][0] ?? []; // ring luar

      $points = [];
      foreach ($coords as $point) {
          // GeoJSON: [lng, lat]
          $lng = number_format((float)$point[0], 7, '.', '');
          $lat = number_format((float)$point[1], 7, '.', '');
          $points[] = "{$lng} {$lat}";
      }

      return "{$type}((" . implode(', ', $points) . "))";
  }

  private static function valueToString(mixed $value): string
  {
      if ($value === null) {
          return 'NULL';
      }

      if (is_bool($value)) {
          return $value ? 'true' : 'false';
      }

      if (is_int($value) || is_float($value)) {
          return (string) $value;
      }

      // String yang ternyata JSON → decode dulu biar konsisten
      if (is_string($value)) {
          $decoded = json_decode($value, true);
          if (json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || is_object($decoded))) {
              $value = $decoded;
          } else {
              return $value; // string biasa
          }
      }

      if ($value instanceof CarbonInterface) {
          return $value->toDateTimeString();
      }

      if ($value instanceof BackedEnum) {
          return (string) $value->value;
      }

      if ($value instanceof Expression) {
          return '[SQL Expression]';
      }

      if ($value instanceof Collection) {
          $value = $value->toArray();
      }

      if ($value instanceof JsonSerializable) {
          $value = $value->jsonSerialize();
      }

      // Array / object → normalize (urutkan key)
      if (is_array($value) || is_object($value)) {
          return self::normalizeJson($value);
      }

      if (method_exists($value, '__toString')) {
          return (string) $value;
      }

      return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: gettype($value);
  }

  private static function normalizeJson($data): string
  {
      $data = json_decode(json_encode($data), true); // pastikan pure array
      $data = self::sortKeysRecursive($data);
      return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  }

  private static function sortKeysRecursive($data)
  {
      if (!is_array($data)) {
          return $data;
      }

      // associative → sort by key
      if (array_keys($data) !== range(0, count($data) - 1)) {
          ksort($data);
      }

      foreach ($data as $k => $v) {
          $data[$k] = self::sortKeysRecursive($v);
      }

      return $data;
  }

  protected static function toAttributeArray($value): array
  {
    if (is_array($value)) {
        return $value;
    }

    if ($value instanceof \Illuminate\Database\Eloquent\Model) {
        return $value->getAttributes();
    }

    if ($value instanceof \Illuminate\Support\Collection) {
        // If it's a collection of models, take the first one
        // or decide what makes sense for your use case
        $first = $value->first();
        return $first instanceof \Illuminate\Database\Eloquent\Model
            ? $first->getAttributes()
            : $value->toArray();
    }

    // Fallback
    return (array) $value;
  }

  public static function logNew($new)
  {
    // $note = "";
    // $n = is_array($new) ? $new : $new->toArray();

    // foreach ($n as $k => $v) {
    //   if ($note == "") {
    //     $note .= "Data yang baru: \n";
    //   }
    //   $note .= "[" . $k . "] " . $v . "\n";
    // }
    // return $note;
    $note = '';
    if (is_array($new)) {
        $n = $new;
        $logData = [];
    } else {
        $n = $new->getAttributes();
        $logData = $new->logData ?? [];
    }

    // Override attribute dengan logData
    foreach ($logData as $key => $value) {
        $n[$key] = $value;
    }

    foreach ($n as $k => $v) {

        if ($note === '') {
            $note = "Data yang baru:\n";
        }

        $note .= sprintf(
            "[%s] %s\n",
            $k,
            self::valueToString($v)
        );
    }

    return $note;
  }

  public static function compareChange($old, $new)
  {
    // $note = "";
    // $o = is_array($old) ? $old : $old->toArray();
    // $n = is_array($new) ? $new : $new->toArray();

    // foreach ($o as $k => $v) {
    //   if (isset($n[$k]) && $n[$k] != $v) {
    //     if ($note == "") {
    //       $note .= "Data yang berubah: \n";
    //     }
    //     $note .= "[" . $k . "] " . $v . " => " . $n[$k] . "\n";
    //   }
    // }
    // return $note;
     $note = '';

// Normalize to array of attributes
$o = self::toAttributeArray($old);
$n = self::toAttributeArray($new);

// Merge logData if present (works when $old/$new are models)
if (is_object($old) && !($old instanceof \Illuminate\Support\Collection)) {
    foreach (($old->logData ?? []) as $k => $v) {
        $o[$k] = $v;
    }
}

if (is_object($new) && !($new instanceof \Illuminate\Support\Collection)) {
    foreach (($new->logData ?? []) as $k => $v) {
        $n[$k] = $v;
    }
}

    foreach ($o as $k => $v) {

        if (!array_key_exists($k, $n)) {
            continue;
        }

        if ($k === 'geofence_area') {
            $oldValue = self::normalizeGeometry($v);
            $newValue = self::normalizeGeometry($n[$k]);
        } else {
            $oldValue = self::valueToString($v);
            $newValue = self::valueToString($n[$k]);
        }
        
        if ($oldValue === $newValue) {
            continue;
        }

        if ($note === '') {
            $note = "Data yang berubah:\n";
        }

        $note .= sprintf(
            "[%s] %s => %s\n",
            $k,
            $oldValue,
            $newValue
        );
    }

    return $note;
  }

  // public static function logNew($new)
  // {
  //   $note = "";
  //   $n = is_array($new) ? $new : $new->toArray();

  //   foreach ($n as $k => $v) {
  //     if ($note == "") {
  //       $note .= "Data yang baru: \n";
  //     }
  //     $note .= "[" . $k . "] " . $v . "\n";
  //   }
  //   return $note;
  // }
  // private static function valueToString(mixed $value): string
  // {
  //     if ($value === null) {
  //         return 'NULL';
  //     }

  //     if (is_bool($value)) {
  //         return $value ? 'true' : 'false';
  //     }

  //     if (is_int($value) || is_float($value) || is_string($value)) {
  //         return (string) $value;
  //     }

  //     if ($value instanceof CarbonInterface) {
  //         return $value->toDateTimeString();
  //     }

  //     if ($value instanceof BackedEnum) {
  //         return (string) $value->value;
  //     }

  //     if ($value instanceof Expression) {
  //         // DB::raw()
  //         return '[SQL Expression]';
  //     }

  //     // if ($value instanceof Geometry) {
  //     //     // Point, Polygon, LineString, MultiPolygon, dll.
  //     //     return method_exists($value, 'toWkt')
  //     //         ? $value->toWkt()
  //     //         : json_encode($value, JSON_UNESCAPED_UNICODE);
  //     // }

  //     if ($value instanceof Collection) {
  //         return json_encode(
  //             $value->toArray(),
  //             JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
  //         );
  //     }

  //     if ($value instanceof JsonSerializable) {
  //         return json_encode(
  //             $value,
  //             JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
  //         );
  //     }

  //     if (is_array($value)) {
  //         return json_encode(
  //             $value,
  //             JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
  //         );
  //     }

  //     if (method_exists($value, '__toString')) {
  //         return (string) $value;
  //     }

  //     return json_encode(
  //         $value,
  //         JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
  //     ) ?: gettype($value);
  // }
  // public static function compareChange($old,$new){
  //   // $note = "";
  //   // $o = is_array($old) ? $old : $old->toArray();
  //   // $n = is_array($new) ? $new : $new->toArray();

  //   // foreach ($o as $k => $v) {
  //   //   if (isset($n[$k]) && $n[$k] != $v) {
  //   //     if ($note == "") {
  //   //       $note .= "Data yang berubah: \n";
  //   //     }
  //   //     $note .= "[" . $k . "] " . $v . " => " . $n[$k] . "\n";
  //   //   }
  //   // }
  //   // return $note;
  //   $note = '';

  //   $o = is_array($old)
  //       ? $old
  //       : $old->getAttributes();

  //   $n = is_array($new)
  //       ? $new
  //       : $new->getAttributes();

  //     foreach (($old->logData ?? []) as $k => $v) {
  //       $o[$k] = $v;
  //     }

  //     foreach (($new->logData ?? []) as $k => $v) {
  //       $n[$k] = $v;
  //     }

  //   foreach ($o as $k => $v) {

  //       if (!array_key_exists($k, $n)) {
  //           continue;
  //       }

  //       if ($k === 'geofence_area') {
  //           $oldValue = self::normalizeGeometry($v);
  //           $newValue = self::normalizeGeometry($n[$k]);
  //       } else {
  //           $oldValue = self::valueToString($v);
  //           $newValue = self::valueToString($n[$k]);
  //       }
        
  //       if ($oldValue === $newValue) {
  //           continue;
  //       }

  //       if ($note === '') {
  //           $note = "Data yang berubah:\n";
  //       }

  //       $note .= sprintf(
  //           "[%s] %s => %s\n",
  //           $k,
  //           $oldValue,
  //           $newValue
  //       );
  //   }

  //   return $note;
  // }

  public static function http_request($url)
  {
    // persiapkan curl
    $ch = curl_init();

    // set url
    curl_setopt($ch, CURLOPT_URL, $url);

    // return the transfer as a string
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);

    // $output contains the output string
    $output = curl_exec($ch);

    // tutup curl
    curl_close($ch);

    // mengembalikan hasil curl
    return $output;
  }

  public static function thumbnail_youtube($url)
  {
    $data = self::http_request("https://noembed.com/embed?url=https://www.youtube.com/watch?v=" . $url);
    $data = json_decode($data, TRUE);
    return $data['thumbnail_url'] ?? "";
  }


  public static function getMillis()
  {
    return round(microtime(true) * 1000);
  }

  public static function manualMillis($strDate)
  {
    $date = new \DateTime($strDate);
    return round((float)($date->format("U") . "." . $date->format("U")) * 1000);
  }

  public static function utcMillis($strDate)
  {
    // date local to utc millis
    $date = new \DateTime($strDate);
    $date->sub(new \DateInterval('PT7H'));
    return round((float)($date->format("U") . "." . $date->format("v")) * 1000);
  }

  public static function utcDateToIdnDate($strDate)
  {
    // date local to utc millis
    $date = new \DateTime($strDate);
    $date->add(new \DateInterval('PT7H'));
    return $date->format('Y-m-d\TH:i:s.v\Z');
  }


  public static function millisToDateUTC($millis)
  {
    // date local to utc millis
    $date = date("Y-m-d H:i:s", $millis / 1000);
    return $date;
    // $date->sub(new \DateInterval('PT7H'));
    // return round((float)($date->format("U").".".$date->format("v"))*1000);
  }

  public static function millisToDateFullUTC($millis)
  {
    // date local to utc millis
    $date = date("Y-m-d\TH:i:s.v\Z", $millis / 1000);
    return $date;
    // $date->sub(new \DateInterval('PT7H'));
    // return round((float)($date->format("U").".".$date->format("v"))*1000);
  }

  // public static function millisToDateLocal($millis){
  //   // date local to utc millis
  //   $date = new \DateTime(self::millisToDateUTC($millis));
  //   $date->add(new \DateInterval('PT7H'));
  //   return $date->format('Y-m-d H:i:s');
  // }

  public static function timestamp()
  {
    $date = new \DateTime();
    return $date->format("YmdHisv");
  }

  public static function roman($number)
  {
    $map = array('M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1);
    $returnValue = '';
    while ($number > 0) {
      foreach ($map as $roman => $int) {
        if ($number >= $int) {
          $number -= $int;
          $returnValue .= $roman;
          break;
        }
      }
    }
    return $returnValue;
  }

  public static function formatNo($kode, $no_urut = "0001", $date = "")
  {
    if (!$date) {
      $date = date("Y-m-d");
    }

    $arrDate = explode("-", $date);
    return $kode . "." . $arrDate[1] . substr($arrDate[0], 2, 2) . $no_urut;

    // $part1=$arrDate[1].substr($arrDate[0],2,2).$no_urut;
    // $part2=$kode."/ARTI/".self::roman((int)$arrDate[1])."/".$arrDate[0];
    // return [
    //   $part1,
    //   $part2
    // ];
  }

  public static function nextNo($no)
  {
    $split = explode(".", $no);
    $noUrutInt = (int) substr($split[1], 4, strlen($split[1]) - 4) + 1;
    $noUrutStr = str_pad($noUrutInt, 4, "0", STR_PAD_LEFT);
    $split[1] = substr($split[1], 0, 4) . $noUrutStr;
    return implode(".",$split);
    // $split = explode("/",$no); 
    // $noUrutInt = (int) substr( $split[0], 4, strlen( $split[0] ) - 4) + 1;
    // $noUrutStr = str_pad( $noUrutInt, 4, "0", STR_PAD_LEFT );
    // $split[0] = substr($split[0], 0, 4).$noUrutStr;
    // return implode($split,"/");
  }


  public static function mime($ext)
  {
    $result = [
      "contentType" => "",
      "exportType"  => "",
      "dataBase64"  => "",
      "ext"         => $ext
    ];

    switch ($ext) {
      case 'csv':
        $result["contentType"] = "application/csv";
        $result["exportType"] = \Maatwebsite\Excel\Excel::CSV;
        break;

      case 'xls':
        $result["contentType"] = "application/vnd.ms-excel";
        $result["exportType"] = \Maatwebsite\Excel\Excel::XLSX;
        break;

      case 'xlsx':
        $result["contentType"] = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet";
        $result["exportType"] = \Maatwebsite\Excel\Excel::XLSX;
        break;

      case 'pdf':
        $result["contentType"] = "application/pdf";
        $result["exportType"] = \Maatwebsite\Excel\Excel::DOMPDF;
        // $result["exportType"]=\Maatwebsite\Excel\Excel::PDF;
        break;

      default:
        // code...
        break;
    }

    $result["dataBase64"] = "data:" . $result["contentType"] . ";base64,";
    return $result;
  }

  public static function dateDiff($date_1, $date_2)
  {
    // $date2 = strtotime("2018-09-21 10:44:01");

    // Declare and define two dates
    $date1 = strtotime($date_1);
    $date2 = strtotime($date_2);

    $diff = $date2 - $date1;
    // Formulate the Difference between two dates
    $diff = abs($date2 - $date1);
    
    
    // To get the year divide the resultant date into
    // total seconds in a year (365*60*60*24)
    $years = floor($diff / (365*60*60*24));
    
    
    // To get the month, subtract it with years and
    // divide the resultant date into
    // total seconds in a month (30*60*60*24)
    $months = floor(($diff - $years * 365*60*60*24)
                                   / (30*60*60*24));
    
    
    // To get the day, subtract it with years and
    // months and divide the resultant date into
    // total seconds in a days (60*60*24)
    $days = floor(($diff - $years * 365*60*60*24 -
                 $months*30*60*60*24)/ (60*60*24));
    
    
    // To get the hour, subtract it with years,
    // months & seconds and divide the resultant
    // date into total seconds in a hours (60*60)
    $hours = floor(($diff - $years * 365*60*60*24
           - $months*30*60*60*24 - $days*60*60*24)
                                       / (60*60));
    
    
    // To get the minutes, subtract it with years,
    // months, seconds and hours and divide the
    // resultant date into total seconds i.e. 60
    $minutes = floor(($diff - $years * 365*60*60*24
             - $months*30*60*60*24 - $days*60*60*24
                              - $hours*60*60)/ 60);
    
    
    // To get the minutes, subtract it with years,
    // months, seconds, hours and minutes
    $seconds = floor(($diff - $years * 365*60*60*24
             - $months*30*60*60*24 - $days*60*60*24
                    - $hours*60*60 - $minutes*60));

    // Print the result
    // printf("%d years, %d months, %d days, %d hours, "
    //      . "%d minutes, %d seconds", $years, $months,
    //              $days, $hours, $minutes, $seconds);

    // return "{$years} years, {$months} months, {$days} days, {$hours} hours, "
    //      . "{$minutes} minutes, {$seconds} seconds";

    return [
      "year"=>$years,
      "months"=>$months,
      "days"=>$days,
      "hours"=>$hours,
      "minutes"=>$minutes,
      "seconds"=>$seconds,
    ];
  }

  public static function hoursDiff($date1,$date2){
    //minute matter, seconds no.
    // ordinal no matter
    $datetime1 = \DateTime::createFromFormat('Y-m-d H:i:s', $date1);
    $datetime2 = \DateTime::createFromFormat('Y-m-d H:i:s', $date2);

    $interval = $datetime1->diff($datetime2);
    return ($interval->days * 24) + $interval->h + ($interval->i / 60);
  }


  public static function queryCheck($value,$key,$q,$request=""){
    if(array_search($value['type'],['string','number'])!==false && $value['value_1']!==''){
  
      if($value["operator"]=='exactly_same'){
        $q->Where($key, $value["value_1"]);
      }

      if($value["operator"]=='exactly_not_same'){
        $q->Where($key,"!=", $value["value_1"]);
      }

      if($value["operator"]=='same'){
        $v_val1=explode(",",$value["value_1"]);
        $q->where(function ($q1)use($v_val1,$key){
          foreach ($v_val1 as $k1 => $v1) {
            $q1->orwhere($key,"like", '%'.$v1.'%');
          }
        });
      }

      if($value["operator"]=='not_same'){
        $v_val1=explode(",",$value["value_1"]);
        $q->where(function ($q1)use($v_val1,$key){
          foreach ($v_val1 as $k1 => $v1) {
            $q1->orwhere($key,"not like", '%'.$v1.'%');
          }
        });
      }

      if($value["operator"]=='more_then'){
        $q->Where($key,">", $value["value_1"]);
      }
      
      if($value["operator"]=='more_and'){
        $q->Where($key,">=", $value["value_1"]);
      }

      if($value["operator"]=='less_then'){
        $q->Where($key,"<", $value["value_1"]);
      }

      if($value["operator"]=='less_and'){
        $q->Where($key,"<=", $value["value_1"]);
      }
    }

    if(array_search($value['type'],['date','datetime'])!==false){
      if($value['value_1'] || $value['value_2']){
        $date_from = $value['value_1'];
        if(!$date_from)
        throw new MyException([ "message" => "Date From pada ".$value['label']." harus diisi" ], 400);
  
        if(!strtotime($date_from))
        throw new MyException(["message"=>"Format Date pada ".$value['label']." From Tidak Cocok"], 400);

      
        $date_to = $value['value_2'];                
        if(!$date_to)
        throw new MyException([ "message" => "Date To pada ".$value['label']." harus diisi" ], 400);
      
        if(!strtotime($date_to))
        throw new MyException(["message"=>"Format Date To pada ".$value['label']." Tidak Cocok"], 400);
    
        if($value['operator']=="specific"){
          $date_from = date($value['type']=='datetime'?"Y-m-d H:i:s.v" :"Y-m-d",strtotime($date_from));
          $date_to = date($value['type']=='datetime'?"Y-m-d H:i:s.v" :"Y-m-d",strtotime($date_to));
          if(strtotime($date_from)>strtotime($date_to))
          throw new MyException(["message"=>"Pada ".$value['label']." Ada kesalahan, Cek kembali Date From dan To"], 400);
          
          $q->whereBetween($key,[$date_from,$date_to]);
        }
        
        if($value['operator']=="fullday"){
          $date_from = date("Y-m-d",strtotime($date_from))." 00:00:00.000";
          $date_to = date("Y-m-d",strtotime($date_to))." 23:59:59.999";

          if(strtotime($date_from)>strtotime($date_to))
          throw new MyException(["message"=>"Pada ".$value['label']." Ada kesalahan, Cek kembali Date From dan To"], 400);

          $q->where($key,">=",$date_from);
          $q->where($key,"<=",$date_to);
        }
      }
    }

    if(array_search($value['type'],['select'])!==false && $value['value_1']!==''){ 
      if($value["operator"]=='exactly_same'){
        $q->Where($key, $value["value_1"]);
      }

      if($value["operator"]=='exactly_not_same'){
        $q->Where($key,"!=", $value["value_1"]);
      }
    }
  }

  public static function queryCheckP1($alias,$value,$key,$q,$table=""){
    $nkey = str_replace($alias."_","",$key);
    if($table=="") $table = $alias;

    if(array_search($value['type'],['string','number'])!==false && $value['value_1']!==''){
  
      if($value["operator"]=='exactly_same'){
        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,$value['value_1']);          
        });
      }

      if($value["operator"]=='exactly_not_same'){
        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'!=',$value['value_1']);          
        });
      }

      if($value["operator"]=='same'){
        $v_val1=explode(",",$value["value_1"]);

        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$v_val1) {
          $q1->from($table)->select('id');
          $q1->where(function ($q2)use($v_val1,$nkey){
            foreach ($v_val1 as $k1 => $v1) {
              $q2->orwhere($nkey,"like", '%'.$v1.'%');
            }
          });          
        });
      }

      if($value["operator"]=='not_same'){
        $v_val1=explode(",",$value["value_1"]);

        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$v_val1) {
          $q1->from($table)->select('id');
          $q1->where(function ($q2)use($v_val1,$nkey){
            foreach ($v_val1 as $k1 => $v1) {
              $q2->orwhere($nkey,"not like", '%'.$v1.'%');
            }
          });          
        });
      }

      if($value["operator"]=='more_then'){
        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'>',$value['value_1']);          
        });
      }
      
      if($value["operator"]=='more_and'){
        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'>=',$value['value_1']);          
        });
      }

      if($value["operator"]=='less_then'){
        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'<',$value['value_1']);          
        });
      }

      if($value["operator"]=='less_and'){
        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'<=',$value['value_1']);          
        });
      }
    }

    if(array_search($value['type'],['date','datetime'])!==false){
      if($value['value_1'] || $value['value_2']){
        $date_from = $value['value_1'];
        if(!$date_from)
        throw new MyException([ "message" => "Date From pada ".$value['label']." harus diisi" ], 400);
  
        if(!strtotime($date_from))
        throw new MyException(["message"=>"Format Date pada ".$value['label']." From Tidak Cocok"], 400);

      
        $date_to = $value['value_2'];                
        if(!$date_to)
        throw new MyException([ "message" => "Date To pada ".$value['label']." harus diisi" ], 400);
      
        if(!strtotime($date_to))
        throw new MyException(["message"=>"Format Date To pada ".$value['label']." Tidak Cocok"], 400);
    
        if($value['operator']=="specific"){
          $date_from = date($value['type']=='datetime'?"Y-m-d H:i:s.v" :"Y-m-d",strtotime($date_from));
          $date_to = date($value['type']=='datetime'?"Y-m-d H:i:s.v" :"Y-m-d",strtotime($date_to));
          if(strtotime($date_from)>strtotime($date_to))
          throw new MyException(["message"=>"Pada ".$value['label']." Ada kesalahan, Cek kembali Date From dan To"], 400);
          
          $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$date_from,$date_to) {
            $q1->from($table)
            ->select('id')->whereBetween($nkey,[$date_from,$date_to]);          
          });
        }
        
        if($value['operator']=="fullday"){
          $date_from = date("Y-m-d",strtotime($date_from))." 00:00:00.000";
          $date_to = date("Y-m-d",strtotime($date_to))." 23:59:59.999";

          if(strtotime($date_from)>strtotime($date_to))
          throw new MyException(["message"=>"Pada ".$value['label']." Ada kesalahan, Cek kembali Date From dan To"], 400);

          $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$date_from,$date_to) {
            $q1->from($table)
            ->select('id')->where($nkey,">=",$date_from)->where($nkey,"<=",$date_to);          
          });
        }
      }
    }

    if(array_search($value['type'],['select'])!==false && $value['value_1']!==''){ 
      if($value["operator"]=='exactly_same'){
        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,$value['value_1']);          
        });
      }

      if($value["operator"]=='exactly_not_same'){
        $q->whereIn($alias.'_id', function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,"!=",$value['value_1']);          
        });
      }
    }
  }

  public static function queryCheckP1Dif($alias,$value,$key,$q,$table="",$pk=""){
    $nkey = str_replace($alias."_","",$key);
    $pk_id = $pk ? $pk : $alias.'_id';
    if($table=="") $table = $alias;

    if(array_search($value['type'],['string','number'])!==false && $value['value_1']!==''){
  
      if($value["operator"]=='exactly_same'){
        $q->whereIn($pk_id, function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,$value['value_1']);          
        });
      }

      if($value["operator"]=='exactly_not_same'){
        $q->whereIn($pk_id, function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'!=',$value['value_1']);          
        });
      }

      if($value["operator"]=='same'){
        $v_val1=explode(",",$value["value_1"]);

        $q->whereIn($pk_id, function($q1)use($table,$nkey,$v_val1) {
          $q1->from($table)->select('id');
          $q1->where(function ($q2)use($v_val1,$nkey){
            foreach ($v_val1 as $k1 => $v1) {
              $q2->orwhere($nkey,"like", '%'.$v1.'%');
            }
          });          
        });
      }

      if($value["operator"]=='not_same'){
        $v_val1=explode(",",$value["value_1"]);

        $q->whereIn($pk_id, function($q1)use($table,$nkey,$v_val1) {
          $q1->from($table)->select('id');
          $q1->where(function ($q2)use($v_val1,$nkey){
            foreach ($v_val1 as $k1 => $v1) {
              $q2->orwhere($nkey,"not like", '%'.$v1.'%');
            }
          });          
        });
      }

      if($value["operator"]=='more_then'){
        $q->whereIn($pk_id, function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'>',$value['value_1']);          
        });
      }
      
      if($value["operator"]=='more_and'){
        $q->whereIn($pk_id, function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'>=',$value['value_1']);          
        });
      }

      if($value["operator"]=='less_then'){
        $q->whereIn($pk_id, function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'<',$value['value_1']);          
        });
      }

      if($value["operator"]=='less_and'){
        $q->whereIn($pk_id, function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,'<=',$value['value_1']);          
        });
      }
    }

    if(array_search($value['type'],['date','datetime'])!==false){
      if($value['value_1'] || $value['value_2']){
        $date_from = $value['value_1'];
        if(!$date_from)
        throw new MyException([ "message" => "Date From pada ".$value['label']." harus diisi" ], 400);
  
        if(!strtotime($date_from))
        throw new MyException(["message"=>"Format Date pada ".$value['label']." From Tidak Cocok"], 400);

      
        $date_to = $value['value_2'];                
        if(!$date_to)
        throw new MyException([ "message" => "Date To pada ".$value['label']." harus diisi" ], 400);
      
        if(!strtotime($date_to))
        throw new MyException(["message"=>"Format Date To pada ".$value['label']." Tidak Cocok"], 400);
    
        if($value['operator']=="specific"){
          $date_from = date($value['type']=='datetime'?"Y-m-d H:i:s.v" :"Y-m-d",strtotime($date_from));
          $date_to = date($value['type']=='datetime'?"Y-m-d H:i:s.v" :"Y-m-d",strtotime($date_to));
          if(strtotime($date_from)>strtotime($date_to))
          throw new MyException(["message"=>"Pada ".$value['label']." Ada kesalahan, Cek kembali Date From dan To"], 400);
          
          $q->whereIn($pk_id, function($q1)use($table,$nkey,$date_from,$date_to) {
            $q1->from($table)
            ->select('id')->whereBetween($nkey,[$date_from,$date_to]);          
          });
        }
        
        if($value['operator']=="fullday"){
          $date_from = date("Y-m-d",strtotime($date_from))." 00:00:00.000";
          $date_to = date("Y-m-d",strtotime($date_to))." 23:59:59.999";

          if(strtotime($date_from)>strtotime($date_to))
          throw new MyException(["message"=>"Pada ".$value['label']." Ada kesalahan, Cek kembali Date From dan To"], 400);

          $q->whereIn($pk_id, function($q1)use($table,$nkey,$date_from,$date_to) {
            $q1->from($table)
            ->select('id')->where($nkey,">=",$date_from)->where($nkey,"<=",$date_to);          
          });
        }
      }
    }

    if(array_search($value['type'],['select'])!==false && $value['value_1']!==''){ 
      if($value["operator"]=='exactly_same'){
        $q->whereIn($pk_id, function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,$value['value_1']);          
        });
      }

      if($value["operator"]=='exactly_not_same'){
        $q->whereIn($pk_id, function($q1)use($table,$nkey,$value) {
          $q1->from($table)
          ->select('id')->where($nkey,"!=",$value['value_1']);          
        });
      }
    }
  }

  public static function queryCheckC1($table,$alias,$value,$key,$q){
    $nkey = str_replace($table."_","",$key);

    if(array_search($value['type'],['string','number'])!==false && $value['value_1']!==''){
  
      if($value["operator"]=='exactly_same'){
        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$value) {
          $q1->from($table)
          ->select($alias.'_id')->where($nkey,$value['value_1']);          
        });
      }

      if($value["operator"]=='exactly_not_same'){
        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$value) {
          $q1->from($table)
          ->select($alias.'_id')->where($nkey,'!=',$value['value_1']);          
        });
      }

      if($value["operator"]=='same'){
        $v_val1=explode(",",$value["value_1"]);

        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$v_val1) {
          $q1->from($table)->select($alias.'_id');
          $q1->where(function ($q2)use($v_val1,$nkey){
            foreach ($v_val1 as $k1 => $v1) {
              $q2->orwhere($nkey,"like", '%'.$v1.'%');
            }
          });          
        });
      }

      if($value["operator"]=='not_same'){
        $v_val1=explode(",",$value["value_1"]);

        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$v_val1) {
          $q1->from($table)->select($alias.'_id');
          $q1->where(function ($q2)use($v_val1,$nkey){
            foreach ($v_val1 as $k1 => $v1) {
              $q2->orwhere($nkey,"not like", '%'.$v1.'%');
            }
          });          
        });
      }

      if($value["operator"]=='more_then'){
        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$value) {
          $q1->from($table)
          ->select($alias.'_id')->where($nkey,'>',$value['value_1']);          
        });
      }
      
      if($value["operator"]=='more_and'){
        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$value) {
          $q1->from($table)
          ->select($alias.'_id')->where($nkey,'>=',$value['value_1']);          
        });
      }

      if($value["operator"]=='less_then'){
        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$value) {
          $q1->from($table)
          ->select($alias.'_id')->where($nkey,'<',$value['value_1']);          
        });
      }

      if($value["operator"]=='less_and'){
        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$value) {
          $q1->from($table)
          ->select($alias.'_id')->where($nkey,'<=',$value['value_1']);          
        });
      }
    }

    if(array_search($value['type'],['date','datetime'])!==false){
      if($value['value_1'] || $value['value_2']){
        $date_from = $value['value_1'];
        if(!$date_from)
        throw new MyException([ "message" => "Date From pada ".$value['label']." harus diisi" ], 400);
  
        if(!strtotime($date_from))
        throw new MyException(["message"=>"Format Date pada ".$value['label']." From Tidak Cocok"], 400);

      
        $date_to = $value['value_2'];                
        if(!$date_to)
        throw new MyException([ "message" => "Date To pada ".$value['label']." harus diisi" ], 400);
      
        if(!strtotime($date_to))
        throw new MyException(["message"=>"Format Date To pada ".$value['label']." Tidak Cocok"], 400);
    
        if($value['operator']=="specific"){
          $date_from = date($value['type']=='datetime'?"Y-m-d H:i:s.v" :"Y-m-d",strtotime($date_from));
          $date_to = date($value['type']=='datetime'?"Y-m-d H:i:s.v" :"Y-m-d",strtotime($date_to));
          if(strtotime($date_from)>strtotime($date_to))
          throw new MyException(["message"=>"Pada ".$value['label']." Ada kesalahan, Cek kembali Date From dan To"], 400);
          
          $q->whereIn('id', function($q1)use($table,$alias,$nkey,$date_from,$date_to) {
            $q1->from($table)
            ->select($alias.'_id')->whereBetween($nkey,[$date_from,$date_to]);          
          });
        }
        
        if($value['operator']=="fullday"){
          $date_from = date("Y-m-d",strtotime($date_from))." 00:00:00.000";
          $date_to = date("Y-m-d",strtotime($date_to))." 23:59:59.999";

          if(strtotime($date_from)>strtotime($date_to))
          throw new MyException(["message"=>"Pada ".$value['label']." Ada kesalahan, Cek kembali Date From dan To"], 400);

          $q->whereIn('id', function($q1)use($table,$alias,$nkey,$date_from,$date_to) {
            $q1->from($table)
            ->select($alias.'_id')->where($nkey,">=",$date_from)->where($nkey,"<=",$date_to);          
          });
        }
      }
    }

    if(array_search($value['type'],['select'])!==false && $value['value_1']!==''){ 
      if($value["operator"]=='exactly_same'){
        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$value) {
          $q1->from($table)
          ->select($alias.'_id')->where($nkey,$value['value_1']);          
        });
      }

      if($value["operator"]=='exactly_not_same'){
        $q->whereIn('id', function($q1)use($table,$alias,$nkey,$value) {
          $q1->from($table)
          ->select($alias.'_id')->where($nkey,"!=",$value['value_1']);          
        });
      }
    }
  }

  public static function queryOrderP1($mq,$alias,$pk_id,$keyval,$keysort,$table=""){
    $nkey = str_replace($alias."_","",$keyval);
    if($table=="") $table = $alias;

    $mq = $mq->orderBy(function($q)use($table,$pk_id,$nkey){
      $q->from($table." as u")
      ->select("u.".$nkey)
      ->whereColumn("u.id",$pk_id);
    },$keysort);


    return $mq;
  }

  // public static function queryOrderC1($mq,$alias,$pk_id,$keyval,$keysort,$table=""){
  //   $nkey = str_replace($alias."_","",$keyval);
  //   if($table=="") $table = $alias;

  //   $mq = $mq->orderBy(function($q)use($table,$pk_id,$nkey){
  //     $q->from($table." as u")
  //     ->select("u.".$nkey)
  //     ->whereColumn("u.".$pk_id,$pk_id);
  //   },$keysort);


  //   return $mq;
  // }


  
  // public static function generateKey($password, $salt) {
  //   return substr(hash('sha256', $password . $salt, true), 0, 32);
  //   // return substr(base64_encode(hash('sha256', $password . $salt, true)), 0, 32);
  // }

  public static function generateRandomString(int $length = 5): string {
    // Pastikan panjang minimal 1
    // if ($length < 1) {
    //     throw new InvalidArgumentException("Length must be at least 1");
    // }

    // Hitung jumlah byte yang dibutuhkan
    $bytes = ceil($length / 2); // Setiap byte menghasilkan 2 karakter hex

    // Generate random bytes dan konversi ke hex
    $randomHex = bin2hex(random_bytes($bytes));

    // Potong string agar sesuai dengan panjang yang diinginkan
    return substr($randomHex, 0, $length);
  }

  public static function generateSecureComplexString(int $length = 5): string {
    // Karakter yang diinginkan: huruf besar, huruf kecil, angka, simbol
    $charset = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()-_=+[]{}|;:,.<>?';

    // // Pastikan panjang minimal 1
    // if ($length < 1) {
    //     throw new InvalidArgumentException("Length must be at least 1");
    // }

    // Hitung jumlah byte yang dibutuhkan
    $bytes = random_bytes($length); // Menghasilkan byte acak

    // Pemetaan byte ke karakter dalam $charset
    $result = '';
    $maxIndex = strlen($charset) - 1;

    foreach (str_split($bytes) as $byte) {
        $result .= $charset[ord($byte) % $maxIndex]; // Menggunakan modulus untuk memilih karakter acak dari charset
    }

    return substr($result, 0, $length);
  }

  public static function encryptText($plainText) {  
    return openssl_encrypt($plainText, 'aes-256-cbc', self::$en_de_skey, 0, self::$en_de_iv);
  }

  public static function decryptText($encryptedText) {
    return openssl_decrypt($encryptedText, 'aes-256-cbc', self::$en_de_skey, 0, self::$en_de_iv);
  }

  public static function testCrypt($id=0){
    $plainText = env('MIPP').'|'.$id.'|'.self::generateRandomString(5);
    
    $result = self::encryptText($plainText);
    echo "Encrypted: {$result}\n";

    $decrypted = self::decryptText($result);
    echo "Decrypted: $decrypted\n";
  }


  public static function compare_face($images){

    try {
      $client = new \GuzzleHttp\Client();
      $endpoint = "http://127.0.0.1:5000/compare_face";
      $response = $client->post($endpoint, [
        'multipart' => $images,
        'headers' => [
            'Authorization' => 'Bearer your_token_here', // If authentication is needed
            'Accept'        => 'application/json',
        ]
      ]);
      
      // return ["status_code"=>200,json_decode($response->getBody(), true)];
    
      return response()->json(json_decode($response->getBody(),true),200); // Mengembalikan JSON sebagai array
    
    } catch (\GuzzleHttp\Exception\RequestException  $e) {
      if ($e->hasResponse()) {
        $responseBody = $e->getResponse()->getBody()->getContents();
        // return ["status_code"=>400,json_decode($responseBody)]; // Mengembalikan JSON sebagai array
        return response()->json(json_decode($responseBody,true),400); // Mengembalikan JSON sebagai array
    }

    return response()->json([
      'error' => $e->getMessage()
    ],400); // Mengembalikan JSON sebagai array

    // Jika tidak ada response, kembalikan pesan error umum
    // return ["status_code"=>400,'error' => $e->getMessage()];

    }

  }

}
