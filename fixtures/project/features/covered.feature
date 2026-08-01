@REQ-001
Feature: Covered login
    Scenario: Valid login works
        Given a user exists
        When they sign in
        Then they see the dashboard

    @extra
    Scenario: Extra-tagged scenario
        Given a user exists
        Then nothing else happens
