<?php

/*
 * save student enrollment
 * create new enrollment when adding student
 */
function SaveEnrollment()
{
	global $error, $student_id;

	// Add eventual Dates to $_REQUEST['values'].
	AddRequestedDates( 'values' );

	if ( empty( $_REQUEST['values']['student_enrollment'] ) )
	{
		return;
	}

	foreach ( (array) $_REQUEST['values']['student_enrollment'] as $id => $columns )
	{
		if ( $id == 'new' && empty( $columns['START_DATE'] ) )
		{
			if ( isset( $columns['START_DATE'] ) )
			{
				unset( $_REQUEST['values']['student_enrollment'][$id] );
			}

			continue;
		}

		if ( $id == 'new'
			&& $columns['SCHOOL_ID'] )
		{
			// Check if student already enrolled on that date when inserting START_DATE.
			$found = DBGetOne( "SELECT ID
				FROM student_enrollment
				WHERE STUDENT_ID='" . UserStudentID() . "'
				AND SYEAR='" . UserSyear() . "'
				AND ('" . $columns['START_DATE'] . "' BETWEEN START_DATE AND END_DATE
					OR '" . $columns['START_DATE'] . "'>=START_DATE AND END_DATE IS NULL)" );

			if ( $found )
			{
				unset( $_REQUEST['values']['student_enrollment'][$id] );

				$error[] = _( 'The student is already enrolled on that date, and cannot be enrolled a second time on the date you specified. Please fix, and try enrolling the student again.' );
			}
			elseif ( $columns['SCHOOL_ID'] != UserSchool() )
			{
				$new_school = DBGetOne( "SELECT ID FROM schools
					WHERE SYEAR='" . UserSyear() . "'
					AND ID='" . (int) $columns['SCHOOL_ID'] . "'" );

				if ( ! $new_school
					|| ( User( 'SCHOOLS' )
						&& mb_strpos( User( 'SCHOOLS' ), ',' . $new_school . ',' ) === false ) )
				{
					// Security fix #414 Cross-School Tenant Isolation Bypass
					(new RosarioSIS\Functions\Hacking)->log();
				}

				// @since 5.4 Update current school to enrollment school.
				$_SESSION['UserSchool'] = $new_school;
			}

			continue;
		}

		if ( ! UserStudentID() )
		{
			continue;
		}

		if ( ! empty( $columns['START_DATE'] ) )
		{
			// Check if student already enrolled on that date when updating START_DATE.
			$found = DBGetOne( "SELECT ID
				FROM student_enrollment
				WHERE STUDENT_ID='" . UserStudentID() . "'
				AND SYEAR='" . UserSyear() . "'
				AND ('" . $columns['START_DATE'] . "' BETWEEN START_DATE AND END_DATE
					OR '" . $columns['START_DATE'] . "'>=START_DATE AND END_DATE IS NULL)
				AND ID<>'" . (int) $id . "'" );

			if ( $found )
			{
				unset( $_REQUEST['values']['student_enrollment'][$id] );

				$error[] = _( 'The student is already enrolled on that date, and cannot be enrolled a second time on the date you specified. Please fix, and try enrolling the student again.' );
			}

			continue;
		}

		if ( ! empty( $columns['END_DATE'] ) )
		{
			// @since 12.2 SQL Check if student already enrolled on that date when updating END_DATE
			$found = DBGetOne( "SELECT ID
				FROM student_enrollment
				WHERE STUDENT_ID='" . UserStudentID() . "'
				AND SYEAR='" . UserSyear() . "'
				AND ('" . $columns['END_DATE'] . "' BETWEEN START_DATE AND END_DATE
					OR '" . $columns['END_DATE'] . "'>=START_DATE AND END_DATE IS NULL)
				AND ID<>'" . (int) $id . "'" );

			if ( $found )
			{
				unset( $_REQUEST['values']['student_enrollment'][$id] );

				$error[] = _( 'The student is already enrolled on that date, and cannot be enrolled a second time on the date you specified. Please fix, and try enrolling the student again.' );
			}

			continue;
		}

		if ( ! isset( $columns['START_DATE'] ) )
		{
			continue;
		}

		// @since 5.4 Delete enrollment record if start date is empty.
		// Check first if Student has previous enrollment records.
		$previous_enrollment_school_id = DBGetOne( "SELECT SCHOOL_ID
			FROM student_enrollment
			WHERE STUDENT_ID='" . UserStudentID() . "'
			AND SYEAR='" . UserSyear() . "'
			AND ID<>'" . (int) $id . "'
			AND START_DATE<(SELECT START_DATE
				FROM student_enrollment
				WHERE ID='" . (int) $id . "')
			ORDER BY START_DATE DESC;" );

		if ( $previous_enrollment_school_id )
		{
			DBQuery( "DELETE FROM student_enrollment
				WHERE STUDENT_ID='" . UserStudentID() . "'
				AND SYEAR='" . UserSyear() . "'
				AND ID='" . (int) $id . "';" );

			unset( $_REQUEST['values']['student_enrollment'][$id] );

			if ( $previous_enrollment_school_id != UserSchool() )
			{
				$new_school = DBGetOne( "SELECT ID FROM schools
					WHERE SYEAR='" . UserSyear() . "'
					AND ID='" . (int) $previous_enrollment_school_id . "'" );

				if ( $new_school
					&& ( ! User( 'SCHOOLS' )
						|| mb_strpos( User( 'SCHOOLS' ), ',' . $new_school . ',' ) !== false ) )
				{
					// Security fix #414 Cross-School Tenant Isolation Bypass
					// @since 11.5 Update current school to enrollment school.
					$_SESSION['UserSchool'] = $new_school;
				}
			}
		}
	}

	foreach ( $_REQUEST['values']['student_enrollment'] as $id => $columns )
	{
		$columns['SYEAR'] = UserSyear();

		$where_columns = [ 'STUDENT_ID' => ( UserStudentID() ? UserStudentID() : $student_id ) ];

		if ( $id !== 'new' )
		{
			$where_columns['ID'] = $id;
		}

		DBUpsert(
			'student_enrollment',
			$columns,
			$where_columns,
			( $id === 'new' ? 'insert' : 'update' )
		);
	}
}
