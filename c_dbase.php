<?php
// Copyright 2005-2026 Sergey Shustov.
// License: GPL v2.  See License.txt.

/** Database class */
class CDbase
{
	protected static $Link = array();
	protected static $DefaultName = null;
	
	public static $Host = null;
	public static $Login = null;
	public static $Password = null;
	
	/** Initialize database connection parameters */
	public static function get_link($dbname)
	{
		if (!$dbname) $dbname = self::$DefaultName;
		return isset(self::$Link[$dbname]) ? self::$Link[$dbname] : null;
	}

	/** Get default database name */
	public static function get_default_name() { return self::$DefaultName; }

	/** Normalize a database user name */
	public static function normalize_user_name($login, $host)
	{
		$login = str_replace(array("\\", "'"), array("\\\\", "''"), $login);
		$host = str_replace(array("\\", "'"), array("\\\\", "''"), $host);
		return "'{$login}'@'{$host}'";
	}

	/** Quote a database identifier and escape embedded backticks. */
	protected static function quote_identifier($name)
	{
		return '`'.str_replace('`', '``', $name).'`';
	}

	/** Escape a database password for use in SQL queries */
	protected static function escape_password($password, $link)
	{
		return mysqli_real_escape_string($link, $password);
	}
	
	/** Initialize database connection */
	public static function connect($host, $login, $password, $def_dbname = null)
	{
		self::$Host = $host;
		self::$Login = $login;
		self::$Password = $password;
		self::$DefaultName = $def_dbname;
		
		if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_ERROR);
	}
	
	/** Open/create database. Returns db link on success, throws exception on failure */
	public static function open($dbname)
	{
	    if (!$dbname) $dbname = self::$DefaultName;
	    if (!$dbname) self::on_error("database name is not set");
	    
	    if (!isset(self::$Link[$dbname]))
		{
		    $link = self::try_connect($dbname);
		    
		    if (!$link)
		    {
    		    // Cannect to generic database
    		    $link = self::create_link();
    
    		    // Create the database
    		    @mysqli_query($link, "CREATE DATABASE IF NOT EXISTS ".self::quote_identifier($dbname))
    		    or self::on_error("can't create {$dbname}", $link);
    		    
    		    @mysqli_close($link);
    		    
    		    // Connect to specific database
    		    self::$Link[$dbname] = self::try_connect($dbname);
    		    if (!self::$Link[$dbname]) self::on_error("can't connect to {$dbname}");
		    }
		    else
		    {
		    	self::$Link[$dbname] = $link;
		    }
		}
		
		return self::$Link[$dbname];
	}

	/** Try to connect to a specific database. Returns db link on success, false on failure */
	protected static function try_connect($dbname)
	{
		try
		{
			return @mysqli_connect(self::$Host, self::$Login, self::$Password, $dbname);
		}
		catch (Exception $e)
		{
			return false;
		}
		catch (Error $e)
		{
			return false;
		}
	}

	/** Create link to access database. Returns db link on success, throws exception on failure */
	public static function create_link()
	{
	    try
	    {
		    $link = @mysqli_connect(self::$Host, self::$Login, self::$Password);
	    }
	    catch (Exception $e)
	    {
		    $link = false;
	    }
	    catch (Error $e)
	    {
		    $link = false;
	    }

	    if (!$link) self::on_error("can't connect to ".self::$Host);
	    return $link;
	}
	
	/** Throw an exception */
	public static function on_error($error, $link = null)
	{
	    if ($link) $link = ': '.@mysqli_error($link);
	    throw new Exception("Database failure: {$error}{$link}");
	}
	
	/** Delete database */
	public static function delete($dbname)
	{
	    $link = self::open($dbname);
	    @mysqli_query($link, "DROP DATABASE IF EXISTS ".self::quote_identifier($dbname))
	    or self::on_error("can't delete {$dbname}", $link);
	    
	    unset(self::$Link[$dbname]);
	    CDbTable::on_delete_dbase($dbname);
	}
	
	/** Add user to the databases */
	public static function add_user($login, $password, array $dbases = null)
	{
	    $link = self::create_link();
	    $user = self::normalize_user_name($login, self::$Host);
	    $has_create_user = true;
	    
	    if (function_exists('mysqli_get_server_info'))
	    {
	    	// NOTE: "CREATE USER" was introduced in MySQL 5.0.2
	    	$v = @mysqli_get_server_info($link);
	    	$has_create_user = (float)substr($v, 0, 3) > 4.9;
	    }
	    
	    if ($has_create_user)
	    {
		    $escaped_password = self::escape_password($password, $link);
		    @mysqli_query($link, "CREATE USER {$user} IDENTIFIED BY '{$escaped_password}'")
		    or self::on_error("can't create user {$user}", $link);
	    }
	    
	    if ($dbases) foreach ($dbases as $dbname)
	    {
	        $statement = $has_create_user ? 
	        "GRANT ALL PRIVILEGES ON ".self::quote_identifier($dbname).".* TO {$user} WITH GRANT OPTION" :
	        "GRANT ALL PRIVILEGES ON ".self::quote_identifier($dbname).".* TO {$user} IDENTIFIED BY '".self::escape_password($password, $link)."'";
	        
	        @mysqli_query($link, $statement)
	        or self::on_error("can't grant priviliges to {$user}", $link);
	    }

	    @mysqli_query($link, "FLUSH PRIVILEGES")
	    or self::on_error("can't flush privileges", $link);
	    
	    @mysqli_close($link);
	}
	
	/** Remove user from the databases */
	public static function remove_user($login)
	{
	    $link = self::create_link();
	    $user = self::normalize_user_name($login, self::$Host);
	    
	    @mysqli_query($link, "REVOKE ALL PRIVILEGES, GRANT OPTION FROM {$user}")
	    or self::on_error("can't revoke all privileges from user {$user}", $link);
	    
	    @mysqli_query($link, "DROP USER {$user}")
	    or self::on_error("can't drop user {$user}", $link);

	    @mysqli_close($link);
	}
	
	/** Get normalized user names */
	public static function get_users()
	{
		$arr = array();
		$link = self::create_link();
		$result = @mysqli_query($link, 'SELECT User, Host FROM mysql.user ORDER BY User, Host');
		if (!$result) self::on_error("can't get users", $link);
		
		while ($row = mysqli_fetch_assoc($result))
		{
			$arr[] = self::normalize_user_name($row['User'], $row['Host']);
		}

		mysqli_free_result($result);
		
		@mysqli_close($link);
		return $arr;
	}
	
	/** Get database names */
	public static function get_databases()
	{
	    $arr = array();
	    $link = self::create_link();
	    $db_list = @mysqli_query($link, 'SHOW DATABASES');
	    if (!$db_list) self::on_error("can't get databases", $link);
	    $reserved_tables = ['mysql', 'information_schema', 'performance_schema'];
	    
	    while ($row = mysqli_fetch_assoc($db_list))
	    {
	        if (!in_array($row['Database'], $reserved_tables, true))
	        {
	            $arr[] = $row['Database'];
	        }
	    }

	    mysqli_free_result($db_list);
	    
	    @mysqli_close($link);
	    return $arr;
	}
	
	/** Get database tables */
	public static function get_tables($dbname)
	{
		$arr = array();
	    $link = self::open($dbname);
	    
		// Get table names
	    $tb_result = @mysqli_query($link, "SHOW TABLES FROM ".self::quote_identifier($dbname));

		if ($tb_result)
		{
    		while ($tb_row = @mysqli_fetch_row($tb_result))
    		{
    		    $arr[] = $tb_row[0];
    		}
    		
    		@mysqli_free_result($tb_result);
		}
		
		return $arr;
	}
}
?>