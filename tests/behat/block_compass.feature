@block @block_compass @javascript @accessibility
Feature: The Compass block puts the courses that need attention first
  In order to get back to the course I am working on
  As a student
  I need the Compass block to separate what I have opened from what I have not

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
    And the following "categories" exist:
      | name  | category | idnumber |
      | Cat A | 0        | CATA     |
      | Cat B | 0        | CATB     |
    And the following "courses" exist:
      | fullname | shortname | category | enablecompletion |
      | Course 1 | C1        | CATA     | 1                |
      | Course 2 | C2        | CATA     | 0                |
      | Course 3 | C3        | CATA     | 0                |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
      | student1 | C2     | student |
      | student1 | C3     | student |
    And the following "activities" exist:
      | activity | course | name          | completion |
      | page     | C1     | Tracked page  | 1          |

  Scenario: The course I opened leads, and the ones I never opened are new enrolments
    Given I am on the "C1" "Course" page logged in as "student1"
    And I follow "Dashboard"
    And I turn editing mode on
    And I add the "Compass" block
    And I turn editing mode off
    Then "Compass" "block" should exist
    # The top of the body carries one modulepreload link per client module core does not preload
    # itself wherever the block is: a seventh sibling exists and an eighth does not (core's own five
    # hints sit in the head, under another parent).
    And "//link[@rel='modulepreload'][7]" "xpath_element" should exist
    And "//link[@rel='modulepreload'][8]" "xpath_element" should not exist
    And I should see "Continue where you left off" in the "Compass" "block"
    And I should see "Course 1" in the "Compass" "block"
    # Course 1 tracks completion, so its card's progress comes from get_card_details: the bar's value is
    # the proof that the service answered (a class core does not autoload once made it fail on every miss).
    And I should see "0%" in the "Compass" "block"
    And I should not see "Some progress could not be loaded." in the "Compass" "block"
    And I should see "New enrolments" in the "Compass" "block"
    And I should see "Course 2" in the "Compass" "block"
    # Core's axe step, scoped to this block, runs in every scenario at the point where the most
    # is on screen. It requires the feature's @accessibility tag.
    And the "Compass" "block" should meet accessibility standards with "best-practice" extra tests

  Scenario: The courses that do not fit the strips are counted, not listed
    # Without its title bar the block has no h3 of core's, so the plugin's own headings move
    # one rung up - and this is the one scenario that measures that configuration with axe.
    # The block is still found by "Compass": core puts the plugin name in the section's
    # aria-label when the title is empty (blocks/moodleblock.class.php).
    Given the following config values are set as admin:
      | attention_max    | 1 | block_compass |
      | hide_block_title | 1 | block_compass |
    # An enrolment that starts later is a card of the Starts-soon strip, soonest first, with its pill
    # (ADR-013, 2026-10-08 amendment); the one that does not fit is the strip's heading link, which
    # opens tier 3 on the Scheduled chip.
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 6 | C6        | CATB     |
      | Course 7 | C7        | CATB     |
    And the following "course enrolments" exist:
      | user     | course | role    | timestart    |
      | student1 | C7     | student | ##+20 days## |
      | student1 | C6     | student | ##+10 days## |
    And I am on the "C1" "Course" page logged in as "student1"
    And I follow "Dashboard"
    And I turn editing mode on
    And I add the "Compass" block
    And I turn editing mode off
    Then I should see "Course 1" in the "Compass" "block"
    And I should see "other course" in the "Compass" "block"
    And I should see "Starts soon" in the "Compass" "block"
    And I should see "Course 6" in the "Compass" "block"
    And I should see "Access from" in the "Compass" "block"
    And I should not see "Course 7" in the "Compass" "block"
    When I click on "Show the other 1 enrolment that starts later in the full course list" "button" in the "Compass" "block"
    # Tier 3 opens on the Scheduled scope with its first category group open, which here holds no
    # later start; the list with no grouping shows every row the scope keeps, whatever group it is in.
    # The grouping is inside the filter line's Organise menu (ADR-015, ADR-025),
    # and a choice closes the menu.
    And I click on "Organise" "button" in the "Compass" "block"
    And I click on "No grouping" "button" in the "Compass" "block"
    Then I should see "Course 7" in the "Compass" "block"
    # Course 3 is an active course tier 1 had no room for; the chip keeps it out of tier 3 too.
    And I should not see "Course 3" in the "Compass" "block"
    # The pill is on screen, so axe measures its colours here, with the other heading ladder.
    And the "Compass" "block" should meet accessibility standards with "best-practice" extra tests

  @javascript
  Scenario: The ghost card opens the grouped course list, the panel filters it by a course field and the search box filters it in place
    Given the following config values are set as admin:
      | attention_max | 1        | block_compass |
      | filter_fields | delivery | block_compass |
    # A select course custom field, visible to everyone, is what the filter panel draws a radio
    # group for; seeded with core's own generators, and the value with the course, the way
    # create_course() saves custom fields.
    And the following "custom field categories" exist:
      | name        | component   | area   | itemid |
      | Course tags | core_course | course | 0      |
    And the following "custom fields" exist:
      | name     | category    | type   | shortname | configdata                                    |
      | Delivery | Course tags | select | delivery  | {"options":"Online\nOn campus\nHybrid","visibility":2} |
    And the following "courses" exist:
      | fullname | shortname | category | customfield_delivery |
      | Course 4 | C4        | CATB     | 1                    |
      | Course 5 | C5        | CATB     | 2                    |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C4     | student |
      | student1 | C5     | student |
    # Seeded so that tier 1 is decided rather than guessed: with one card per strip, Continue is
    # Course 1 (opened last, in the step below) and New shows Course 4 - Courses 4 and 5 are the
    # two never opened, enrolled in the same second, so the name breaks the tie - with a "+1 new"
    # link in its heading for Course 5. Courses 2 and 3 are therefore absent from tier 1, which
    # is what makes the search assertion below about tier 3 and nothing else.
    And the following "last access times" exist:
      | user     | course | lastaccess     |
      | student1 | C2     | ##3 days ago## |
      | student1 | C3     | ##4 days ago## |
    And I am on the "C1" "Course" page logged in as "student1"
    And I follow "Dashboard"
    And I turn editing mode on
    And I add the "Compass" block
    And I turn editing mode off
    # The ghost is a React component and the mount point's fallback is a paragraph with no
    # controls, so an "Explore all" button exists only once the component is running.
    When I click on "Explore all" "button"
    Then I should see "All courses" in the "Compass" "block"
    And I should see "Cat A" in the "Compass" "block"
    And I should see "Cat B" in the "Compass" "block"
    And I should see "Course 2" in the "Compass" "block"
    # The filter panel starts closed (ADR-015 decision 5) and Filters opens it - in the Dashboard's
    # drawer, at the bar's narrow step, under the controls: the sheet is for a narrow screen (ADR-031). Its radio groups and their options are then
    # on screen - all but the option nobody's course carries: an option that would show nothing is not
    # drawn (ADR-024). Hybrid is the third option of the field and no course has it.
    When I click on "Filters" "button" in the "Compass" "block"
    Then I should see "Delivery" in the "Compass" "block"
    And I should see "On campus" in the "Compass" "block"
    And I should not see "Hybrid" in the "Compass" "block"
    # With tier 3 open: both groups and their rows, the filter line and the panel are all on screen
    # here, which is the most this scenario ever shows (a settled search narrows the list to its
    # hits).
    And the "Compass" "block" should meet accessibility standards with "best-practice" extra tests
    # A field option narrows the list to the one course carrying it, in the browser: the
    # live region announces the count, which is what settles the re-render before the negative
    # assertion runs (Course 5 is not in tier 1, so its absence is tier 3's).
    When I click on "Online" "button" in the "Compass" "block"
    Then I should see "1 course shown" in the "Compass" "block"
    And I should see "Course 4" in the "Compass" "block"
    And I should not see "Course 5" in the "Compass" "block"
    When I click on "Clear filters" "button" in the "Compass" "block"
    Then I should see "5 courses shown" in the "Compass" "block"
    # The search is an icon at every width (ADR-023): its button opens the field in place.
    # The field is named by aria-label, which "I set the field" does not look at.
    When I click on "Search my courses" "button" in the "Compass" "block"
    And I set the field with xpath "//div[contains(@class, 'compass-explore-filters')]//input[@type='search' and @aria-label='Search my courses']" to "Course 4"
    # The count settles the race before the negative assertion runs: searching is debounced,
    # and "should not see" fails the instant it finds the text rather than waiting for it to
    # go. The live region says how many rows survived the filter, so waiting for it is waiting
    # for the filter itself. (Course 4 is also in tier 1, so asserting it proves nothing about
    # tier 3 either way.) In this drawer the open field takes the bar's line and its count with it, so
    # the region alone holds the text; "I should see" cannot read it there, because WebDriver calls an
    # element inside a visually hidden one not displayed.
    Then "1 course shown" "text" should exist in the ".compass-explore > [role='status']" "css_element"
    And I should see "Course 4" in the "Compass" "block"
    And I should not see "Course 2" in the "Compass" "block"
    # At the narrow step the open field takes the bar's line and the cluster hides; Escape closes the
    # field, the text staying in force as a chip, and brings the cluster back.
    When I press the escape key
    # The cards are a second component tree over the same rows, and in React a defect in one
    # unmounts the whole block rather than drawing a broken card - so this is the only place
    # that would notice. The reload is what proves the choice was written through core's
    # preferences endpoint: a client that failed to persist it would look correct until the
    # next page load. View is an icon-only button, found by its aria-label, opening a menu whose
    # items are named by their words.
    And I click on "View" "button" in the "Compass" "block"
    And I click on "Cards" "button" in the "Compass" "block"
    Then ".compass-rowcard" "css_element" should exist in the "Compass" "block"
    # The cards are a grid whose column count the client sets from the width it has. Here the
    # block sits in the Dashboard's block drawer, about 315 px wide and under the 640 px the
    # index needs, so the narrow rule is what this page measures: one column, and no index.
    # The two- and three-column rules are pinned by accessibility_rules_test.
    And ".compass-rowcards-1" "css_element" should exist in the "Compass" "block"
    When I reload the page
    # The strip's heading link is the second way into tier 3: it opens on the New scope, so the
    # two never-opened courses are what is counted, and the cards view written before the
    # reload is what draws them.
    And I click on "+1 new" "button" in the "Compass" "block"
    Then I should see "2 courses shown" in the "Compass" "block"
    And ".compass-rowcard" "css_element" should exist in the "Compass" "block"
    # A gesture that opens tier 3 also moves the keyboard there: the section takes focus, so
    # the next Tab lands on its toolbar and not back at the top of the block.
    And the focused element is ".compass-explore" "css_element"

  @javascript
  Scenario: Archiving in Compass removes the course from the Course overview block, and unarchiving brings it back
    # The behaviour is cross-plugin and browser-only, so no PHPUnit test can stand in for it.
    # attention_max 1 is what makes the ghost exist: with the default three, the Background's
    # three courses all fit in tier 1 and there is no "Explore all" to open tier 3 with.
    Given the following config values are set as admin:
      | enablemycourses | 1 |             |
      | attention_max   | 1 | block_compass |
    # A fourth course keeps the ghost alive AFTER the archive: with three, archiving one leaves
    # two, one per strip, nothing over, and no "Explore all" to reopen tier 3 with.
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 4 | C4        | CATB     |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C4     | student |
    And I am on the "C1" "Course" page logged in as "student1"
    And I follow "Dashboard"
    And I turn editing mode on
    And I add the "Compass" block
    And I turn editing mode off
    When I click on "Explore all" "button"
    And I click on "Archive Course 2" "button" in the "Compass" "block"
    # The count is what settles the write before anything is asserted about absence, the way
    # the search scenario waits for the live region rather than racing a debounce.
    Then I should see "Archived" in the "Compass" "block"
    And I should see "1 course" in the "//details[contains(@class, 'compass-group')][.//span[contains(@class, 'compass-group-name') and text()='Archived']]" "xpath_element"
    And I am on the "My courses" page
    And I should not see "Course 2" in the "Course overview" "block"
    # Core's own filter is what proves the row is core's, not a second store of our own.
    And I click on "All" "button" in the "Course overview" "block"
    And I click on "Removed from view" "link" in the "Course overview" "block"
    And I should see "Course 2" in the "Course overview" "block"
    # "Dashboard" is not a core page type for the "I am on the ... page" step; the nav link is.
    When I follow "Dashboard"
    And I click on "Explore all" "button"
    And I click on "Archived" "text" in the "Compass" "block"
    # With the Archived group open: axe cannot see inside a closed details, so this is the one
    # point in the feature where its rows and their controls are measured.
    And the "Compass" "block" should meet accessibility standards with "best-practice" extra tests
    # The archive's rows are held once fetched and filtered in the browser like every other
    # group's: a query nothing archived matches empties the group, and clearing it brings the
    # row back. The search button opens the field first (ADR-023).
    When I click on "Search my courses" "button" in the "Compass" "block"
    And I set the field with xpath "//div[contains(@class, 'compass-explore-filters')]//input[@type='search' and @aria-label='Search my courses']" to "zzz"
    Then I should see "0 courses" in the "//details[contains(@class, 'compass-group')][.//span[contains(@class, 'compass-group-name') and text()='Archived']]" "xpath_element"
    # And a query the archived course does match keeps it: the name map the matcher reads must
    # know the archive's rows too, or they would match nothing whatever their name.
    When I set the field with xpath "//div[contains(@class, 'compass-explore-filters')]//input[@type='search' and @aria-label='Search my courses']" to "Course 2"
    Then I should see "1 course" in the "//details[contains(@class, 'compass-group')][.//span[contains(@class, 'compass-group-name') and text()='Archived']]" "xpath_element"
    And I should see "Course 2" in the "//details[contains(@class, 'compass-group')][.//span[contains(@class, 'compass-group-name') and text()='Archived']]" "xpath_element"
    When I set the field with xpath "//div[contains(@class, 'compass-explore-filters')]//input[@type='search' and @aria-label='Search my courses']" to ""
    # Clearing the search puts the groups above back the way they were, 150 ms later, and the
    # page shifts under the next click: the button is located, the groups reopen, and the click
    # lands on a course link that has moved into its place. The announced count changes only
    # once the cleared query has been applied - three listed courses plus the archived one,
    # held and counted - so waiting for it is waiting for the layout to settle. The field is open: the
    # live region alone holds the count, as in the scenario above.
    Then "4 courses shown" "text" should exist in the ".compass-explore > [role='status']" "css_element"
    And I should see "1 course" in the "//details[contains(@class, 'compass-group')][.//span[contains(@class, 'compass-group-name') and text()='Archived']]" "xpath_element"
    And I should see "Course 2" in the "//details[contains(@class, 'compass-group')][.//span[contains(@class, 'compass-group-name') and text()='Archived']]" "xpath_element"
    And I click on "Unarchive Course 2" "button" in the "Compass" "block"
    # The announcement is made only after the write has been awaited, so waiting for it is
    # waiting for the row to be gone - navigating away on the click would race the write.
    And "Course 2 brought back" "text" should exist in the ".compass-body > [role='alert']" "css_element"
    And I am on the "My courses" page
    And I click on "Removed from view" "button" in the "Course overview" "block"
    And I click on "All" "link" in the "Course overview" "block"
    Then I should see "Course 2" in the "Course overview" "block"

  @javascript
  Scenario: The Compass page shows the block alone, and can be the start page
    # The block's own page is a browser-only surface - a layout with no regions, the theme's
    # heading, core's top-of-body hook - and nothing in PHPUnit loads a page. The page is
    # behind a setting, off by default.
    Given the following config values are set as admin:
      | enable_page | 1 | block_compass |
    And I am on the "C1" "Course" page logged in as "student1"
    When I visit "/blocks/compass/index.php"
    # The theme's own heading is the block's name, and under it the block's content with its
    # sections one rung down; no block drawer, because the base layout has no regions, and no
    # block instance, because the page renders the block's shell itself.
    Then I should see "Compass" in the "#page-header" "css_element"
    And I should see "Continue where you left off" in the ".compass-page" "css_element"
    And I should see "Course 1" in the ".compass-page" "css_element"
    And "#theme_boost-drawers-blocks" "css_element" should not exist
    And "Compass" "block" should not exist
    And "//link[@rel='modulepreload'][7]" "xpath_element" should exist
    And the ".compass-page" "css_element" should meet accessibility standards with "best-practice" extra tests
    # As the site's start page: the site root lands on the page, through core's own redirect
    # for a URL home page, with the value the hook offered as the setting's key.
    And the following config values are set as admin:
      | defaulthomepage | /blocks/compass/index.php |
    When I am on site homepage
    Then I should see "Compass" in the "#page-header" "css_element"
    And I should see "Course 1" in the ".compass-page" "css_element"
    # With the title hidden the theme's header holds no heading; the page keeps its h1,
    # visually hidden by core's own class, at the top of the content, and axe with the
    # best-practice rules still passes over it.
    And the following config values are set as admin:
      | hide_page_title | 1 | block_compass |
    And I reload the page
    Then I should not see "Compass" in the "#page-header" "css_element"
    And "#page-header h1" "css_element" should not exist
    And ".compass-page h1.visually-hidden" "css_element" should exist
    And I should see "Continue where you left off" in the ".compass-page" "css_element"
    And the ".compass-page" "css_element" should meet accessibility standards with "best-practice" extra tests

  @javascript
  Scenario: The open-for-enrolment line lists a course I can join and never one I teach, opens its page and hides until the next sign-in
    # The calendar stays off (its default), so the line is drawn full at the top of the content: its
    # place does not depend on the strip's counts. The courses below are created after the status is
    # set, so the self enrolment instance that course creation adds by default starts enabled and open
    # to new enrolments (the plugin's default status is disabled). Background's C1 to C3 were created
    # before it, with the instance disabled, and student1 is enrolled in them anyway.
    Given the following config values are set as admin:
      | news_enabled | 1 | block_compass |
      | status       | 0 | enrol_self    |
    And the following "categories" exist:
      | name       | category | idnumber |
      | Cat Open   | 0        | CATOPEN  |
      | Cat Solo   | 0        | CATSOLO  |
      | Cat Taught | 0        | CATTEACH |
    And the following "courses" exist:
      | fullname      | shortname | category | startdate    |
      | Open course 1 | OPEN1     | CATOPEN  | ##tomorrow## |
      | Open course 2 | OPEN2     | CATOPEN  | ##tomorrow## |
      | Solo course   | SOLO      | CATSOLO  | ##tomorrow## |
      | Taught course | TAUGHT    | CATTEACH | ##tomorrow## |
    # student1 is a teacher of TAUGHT, whose self enrolment is as open as the others': the line must
    # name its category nowhere, because the user already holds an enrolment there.
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | TAUGHT | editingteacher |
    And I am on the "C1" "Course" page logged in as "student1"
    And I follow "Dashboard"
    And I turn editing mode on
    And I add the "Compass" block
    And I turn editing mode off
    # Three courses are open to student1, in two categories: the group of two is a link named by its
    # accessible label and carries the count, the group of one names its course.
    # TAUGHT is a card of tier 1 like any enrolment, so the line's claims are scoped to the line.
    Then I should see "Open for enrolment" in the "//section[contains(@class, 'compass-news')]" "xpath_element"
    And I should see "3 courses start by" in the "//section[contains(@class, 'compass-news')]" "xpath_element"
    And "//a[@aria-label='Cat Open: 2 courses open for enrolment']" "xpath_element" should exist
    And I should see "2" in the "//a[@aria-label='Cat Open: 2 courses open for enrolment']" "xpath_element"
    And I should see "Cat Solo · Solo course" in the "//section[contains(@class, 'compass-news')]" "xpath_element"
    And I should not see "Cat Taught" in the "//section[contains(@class, 'compass-news')]" "xpath_element"
    And I should not see "Taught course" in the "//section[contains(@class, 'compass-news')]" "xpath_element"
    And the "Compass" "block" should meet accessibility standards with "best-practice" extra tests
    # A group of one leads to the course's enrolment page, and back returns to the Dashboard.
    When I click on "Cat Solo · Solo course" "link" in the "Compass" "block"
    Then I should see "Enrolment options"
    And I should see "Solo course"
    When I press the "back" button in the browser
    Then I should see "3 courses start by" in the "//section[contains(@class, 'compass-news')]" "xpath_element"
    # The × hides the line at once and writes the hiding to the sign-in marker, so a reload keeps it
    # hidden. The page is back (tier 1 is drawn) before the absence is asserted.
    When I click on "Hide until the next sign-in" "button" in the "Compass" "block"
    Then I should not see "Open for enrolment" in the "Compass" "block"
    When I reload the page
    Then I should see "Continue where you left off" in the "Compass" "block"
    And I should not see "Open for enrolment" in the "Compass" "block"
    And "//section[contains(@class, 'compass-news')]" "xpath_element" should not exist
    And the "Compass" "block" should meet accessibility standards with "best-practice" extra tests
